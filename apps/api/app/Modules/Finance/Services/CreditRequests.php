<?php

namespace App\Modules\Finance\Services;

use App\Models\User;
use App\Modules\Audit\AuditLogger;
use App\Modules\Credits\Services\CreditLedger;
use App\Modules\Credits\Services\InsufficientCredits;
use App\Modules\Finance\Models\CreditRequest;
use Illuminate\Support\Facades\DB;

/**
 * Credit awards and manual adjustments under two-person control (M4.5, D-121; F7, F14). One person
 * requests, another approves; approval writes the journal. Every step is in the audit log.
 */
class CreditRequests
{
    public function __construct(
        private readonly CreditLedger $ledger,
        private readonly AuditLogger $audit,
    ) {}

    public function request(User $requester, User $person, string $kind, int $credits, string $note, ?string $reference = null): CreditRequest
    {
        if ($kind === CreditRequest::AWARD && $credits <= 0) {
            throw new FinanceRefused('An award must be more than zero credits.');
        }
        if ($credits === 0) {
            throw new FinanceRefused('An adjustment cannot be zero.');
        }

        return DB::transaction(function () use ($requester, $person, $kind, $credits, $note, $reference) {
            $request = CreditRequest::create([
                'kind' => $kind, 'user_id' => $person->id, 'credits' => $credits, 'note' => $note,
                'related_reference' => $reference, 'status' => CreditRequest::REQUESTED, 'requested_by' => $requester->id,
            ]);
            $this->audit->record("finance.credit_{$kind}_requested", $requester, $request, metadata: ['credits' => $credits, 'related_reference' => $reference]);

            return $request;
        });
    }

    public function decide(User $decider, string $requestId, bool $approve, string $note): CreditRequest
    {
        return DB::transaction(function () use ($decider, $requestId, $approve, $note) {
            $request = CreditRequest::whereKey($requestId)->lockForUpdate()->firstOrFail();
            if ($request->status !== CreditRequest::REQUESTED) {
                throw new FinanceRefused('This request has already been decided.');
            }
            if ($request->requested_by === $decider->id) {
                throw new FinanceRefused('A request must be approved by someone other than the person who made it.');
            }
            $journalId = null;
            if ($approve) {
                $person = $request->user ?? throw new FinanceRefused('The account no longer exists.');
                $reason = ($request->kind === CreditRequest::AWARD ? 'Credits awarded: ' : 'Credit adjustment: ').$request->note;
                try {
                    $journalId = $request->kind === CreditRequest::AWARD
                        ? $this->ledger->award($person, $request->credits, $reason, 'credit_request', $request->id, 'credit-request:'.$request->id, $decider->id)->id
                        : $this->ledger->adjust($person, $request->credits, $reason, 'credit_request', $request->id, 'credit-request:'.$request->id, $decider->id)->id;
                } catch (InsufficientCredits) {
                    throw new FinanceRefused('The person does not have enough credits for this adjustment.');
                }
            }
            $request->forceFill([
                'status' => $approve ? CreditRequest::APPROVED : CreditRequest::REJECTED,
                'decided_by' => $decider->id, 'decided_at' => now(), 'decision_note' => $note, 'journal_id' => $journalId,
            ])->save();
            $this->audit->record("finance.credit_{$request->kind}_".($approve ? 'approved' : 'rejected'), $decider, $request, metadata: ['credits' => $request->credits]);

            return $request;
        });
    }

    public function cancel(User $requester, string $requestId): CreditRequest
    {
        return DB::transaction(function () use ($requester, $requestId) {
            $request = CreditRequest::whereKey($requestId)->lockForUpdate()->firstOrFail();
            if ($request->status !== CreditRequest::REQUESTED || $request->requested_by !== $requester->id) {
                throw new FinanceRefused('Only the person who made an open request can cancel it.');
            }
            $request->forceFill(['status' => CreditRequest::CANCELLED, 'decided_by' => $requester->id, 'decided_at' => now()])->save();
            $this->audit->record("finance.credit_{$request->kind}_cancelled", $requester, $request);

            return $request;
        });
    }
}
