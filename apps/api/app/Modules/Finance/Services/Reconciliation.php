<?php

namespace App\Modules\Finance\Services;

use App\Models\User;
use App\Modules\Audit\AuditLogger;
use App\Modules\Finance\Models\ReconciliationFinding;
use App\Modules\Finance\Models\ReconciliationRun;
use Illuminate\Support\Facades\DB;

/**
 * Reconciliation (M4.5, D-121; M4_PLAN §M4.5). Every check is a read-only query; a run stores what
 * it found. A finding stays open while it is still found and is cleared when a run no longer finds
 * it; staff may resolve one with a note (for example after a refund or a two-person adjustment).
 * Nothing here repairs data.
 */
class Reconciliation
{
    /** check => what staff see */
    public const CHECKS = [
        'paid_without_credits' => 'A successful credit purchase has no credits issued',
        'credits_without_payment' => 'Credits were issued for a payment that is missing or did not succeed',
        'duplicate_issue' => 'A payment issued credits more than once',
        'balance_mismatch' => 'An account balance differs from its entries',
        'books_unbalanced' => 'All credit accounts together do not add up to zero',
        'pending_past_expiry' => 'A payment is still pending well after it should have expired',
        'flagged_payment' => 'A payment was flagged: the provider reported a different amount or currency',
        'late_success_ignored' => 'The provider reported success after the payment had already ended: money may have been taken without credits',
        'refund_without_reversal' => 'A refund or reversal succeeded but the credits taken back were not recorded',
        'reversal_shortfall' => 'Credits had already been spent when a payment was refunded or reversed',
        'undelivered_outbox' => 'A successful payment is still waiting to be delivered',
    ];

    /** Minutes a fresh success may wait for delivery before it is a finding. */
    public const GRACE_MINUTES = 15;

    public function __construct(private readonly AuditLogger $audit) {}

    public function run(string $trigger = 'schedule', ?User $actor = null): ReconciliationRun
    {
        $run = ReconciliationRun::create(['trigger' => $trigger, 'actor_id' => $actor?->id, 'started_at' => now()]);
        $found = $this->find();
        $new = 0;

        DB::transaction(function () use ($run, $found, &$new) {
            $open = ReconciliationFinding::where('status', ReconciliationFinding::OPEN)->lockForUpdate()->get()
                ->keyBy(fn ($f) => "{$f->check}|{$f->subject_type}|{$f->subject_id}");
            foreach ($found as $key => $item) {
                if ($existing = $open->get($key)) {
                    $existing->forceFill(['last_run_id' => $run->id, 'last_seen_at' => now(), 'details' => (object) $item['details']])->save();
                    $open->forget($key);

                    continue;
                }
                ReconciliationFinding::create($item + ['status' => ReconciliationFinding::OPEN, 'first_run_id' => $run->id, 'last_run_id' => $run->id, 'first_seen_at' => now(), 'last_seen_at' => now()]);
                $new++;
            }
            foreach ($open as $gone) {
                $gone->forceFill(['status' => ReconciliationFinding::CLEARED, 'closed_at' => now(), 'last_run_id' => $run->id])->save();
            }
            $run->forceFill(['finished_at' => now(), 'open_findings' => count($found), 'new_findings' => $new, 'cleared_findings' => $open->count()])->save();
        });
        $this->audit->record('finance.reconciliation_run', $actor, $run, metadata: ['trigger' => $trigger, 'open' => $run->open_findings, 'new' => $run->new_findings, 'cleared' => $run->cleared_findings]);

        return $run;
    }

    public function resolve(User $actor, string $findingId, string $note): ReconciliationFinding
    {
        return DB::transaction(function () use ($actor, $findingId, $note) {
            $finding = ReconciliationFinding::whereKey($findingId)->lockForUpdate()->firstOrFail();
            if ($finding->status !== ReconciliationFinding::OPEN) {
                throw new FinanceRefused('This finding is already closed.');
            }
            $finding->forceFill(['status' => ReconciliationFinding::RESOLVED, 'closed_at' => now(), 'resolved_by' => $actor->id, 'resolution_note' => $note])->save();
            $this->audit->record('finance.finding_resolved', $actor, $finding, metadata: ['check' => $finding->check, 'subject_reference' => $finding->subject_reference]);

            return $finding;
        });
    }

    /** @return array<string, array{check: string, subject_type: string, subject_id: string, subject_reference: ?string, details: array<string, mixed>}> */
    public function find(): array
    {
        $grace = now()->subMinutes(self::GRACE_MINUTES);
        $found = [];
        $add = function (string $check, string $type, string $id, ?string $reference, array $details = []) use (&$found) {
            $found["{$check}|{$type}|{$id}"] = ['check' => $check, 'subject_type' => $type, 'subject_id' => $id, 'subject_reference' => $reference, 'details' => $details];
        };

        // Successful purchases older than the grace time with no purchase journal, unless delivery
        // recorded why there was nothing to deliver.
        foreach (DB::select(<<<'SQL'
            SELECT p.id, p.reference, p.amount, p.currency FROM payments p
            WHERE p.status = 'succeeded' AND p.purpose = 'credit_purchase' AND p.succeeded_at < ?
              AND NOT EXISTS (SELECT 1 FROM credit_journals j WHERE j.type = 'purchase' AND j.source_type = 'payment' AND j.source_id = p.id::text)
              AND NOT EXISTS (SELECT 1 FROM payment_outbox o WHERE o.payment_id = p.id AND o.outcome IN ('owner_deleted', 'refunded_before_fulfilment'))
            SQL, [$grace]) as $r) {
            $add('paid_without_credits', 'payment', $r->id, $r->reference, ['amount' => (int) $r->amount, 'currency' => $r->currency]);
        }

        foreach (DB::select(<<<'SQL'
            SELECT j.id, j.source_id FROM credit_journals j
            LEFT JOIN payments p ON p.id::text = j.source_id
            WHERE j.type = 'purchase' AND (p.id IS NULL OR p.status <> 'succeeded')
            SQL) as $r) {
            $add('credits_without_payment', 'credit_journal', $r->id, null, ['payment_id' => $r->source_id]);
        }

        foreach (DB::select(<<<'SQL'
            SELECT source_id, count(*) AS n FROM credit_journals
            WHERE type = 'purchase' AND source_type = 'payment' GROUP BY source_id HAVING count(*) > 1
            SQL) as $r) {
            $add('duplicate_issue', 'payment', $r->source_id, null, ['journals' => (int) $r->n]);
        }

        foreach (DB::select(<<<'SQL'
            SELECT a.id, a.code, a.balance, COALESCE(sum(e.amount), 0) AS total FROM credit_accounts a
            LEFT JOIN credit_entries e ON e.account_id = a.id
            GROUP BY a.id HAVING a.balance <> COALESCE(sum(e.amount), 0)
            SQL) as $r) {
            $add('balance_mismatch', 'credit_account', $r->id, $r->code, ['balance' => (int) $r->balance, 'entries' => (int) $r->total]);
        }

        $total = (int) DB::scalar('SELECT COALESCE(sum(balance), 0) FROM credit_accounts');
        if ($total !== 0) {
            $add('books_unbalanced', 'ledger', 'credits', null, ['total' => $total]);
        }

        foreach (DB::select("SELECT id, reference, expires_at FROM payments WHERE status = 'pending' AND expires_at < ?", [$grace]) as $r) {
            $add('pending_past_expiry', 'payment', $r->id, $r->reference, ['expires_at' => (string) $r->expires_at]);
        }

        foreach (DB::select("SELECT id, reference, flag_reason FROM payments WHERE flagged_at IS NOT NULL AND status = 'pending'") as $r) {
            $add('flagged_payment', 'payment', $r->id, $r->reference, ['reason' => $r->flag_reason]);
        }

        foreach (DB::select(<<<'SQL'
            SELECT DISTINCT p.id, p.reference, p.status FROM payments p
            JOIN payment_events e ON e.payment_id = p.id AND e.type = 'ignored' AND (e.data->>'late_success')::boolean IS TRUE
            WHERE p.status <> 'succeeded'
            SQL) as $r) {
            $add('late_success_ignored', 'payment', $r->id, $r->reference, ['status' => $r->status]);
        }

        foreach (DB::select(<<<'SQL'
            SELECT r.id, p.reference FROM payment_refunds r JOIN payments p ON p.id = r.payment_id
            WHERE r.status = 'succeeded' AND r.credit_reversal_journal_id IS NULL AND r.credits_reversed = 0 AND r.credits_shortfall = 0
              AND EXISTS (SELECT 1 FROM credit_journals j WHERE j.type = 'purchase' AND j.source_id = p.id::text
                          AND NOT EXISTS (SELECT 1 FROM credit_journals rv WHERE rv.reverses_journal_id = j.id))
            SQL) as $r) {
            $add('refund_without_reversal', 'payment_refund', $r->id, $r->reference);
        }

        foreach (DB::select(<<<'SQL'
            SELECT r.id, p.reference, r.credits_shortfall, r.kind FROM payment_refunds r JOIN payments p ON p.id = r.payment_id
            WHERE r.credits_shortfall > 0
            SQL) as $r) {
            $add('reversal_shortfall', 'payment_refund', $r->id, $r->reference, ['shortfall' => (int) $r->credits_shortfall, 'kind' => $r->kind]);
        }

        foreach (DB::select(<<<'SQL'
            SELECT o.id, p.reference, o.attempts, o.last_error FROM payment_outbox o JOIN payments p ON p.id = o.payment_id
            WHERE o.processed_at IS NULL AND o.created_at < ?
            SQL, [$grace]) as $r) {
            $add('undelivered_outbox', 'payment_outbox', $r->id, $r->reference, ['attempts' => (int) $r->attempts]);
        }

        return $found;
    }
}
