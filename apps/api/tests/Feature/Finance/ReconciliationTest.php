<?php

namespace Tests\Feature\Finance;

use App\Models\User;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Credits\Services\CreditLedger;
use App\Modules\Finance\Models\ReconciliationFinding;
use App\Modules\Finance\Services\Reconciliation;
use App\Modules\Payments\Gateway\PaymentGateway;
use App\Modules\Payments\Models\Payment;
use App\Modules\Payments\Services\PaymentLedger;
use App\Modules\Payments\Services\PaymentRefunds;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Credits\BrokenFulfiller;
use Tests\Feature\Identity\IdentityTestCase;

/** M4.5 reconciliation (D-121): what each check finds, clearing, resolving and the guards. */
class ReconciliationTest extends IdentityTestCase
{
    private User $person;

    private User $officer;

    protected function setUp(): void
    {
        parent::setUp();
        Artisan::call('ytp:credit-packages-test');
        $this->person = $this->user('youth');
        $this->officer = $this->user('finance_officer');
    }

    private function start(string $scenario = 'succeed'): Payment
    {
        $id = $this->actingAs($this->person)->postJson('/api/v1/me/credits/purchases', [
            'package' => 'test-50', 'country' => 'ZM', 'accept_terms' => true, 'idempotency_key' => Str::random(24), 'scenario' => $scenario,
        ])->assertCreated()->json('data.id');

        return Payment::findOrFail($id);
    }

    private function paid(): Payment
    {
        return app(PaymentLedger::class)->verify($this->start());
    }

    /** Writes data the guards would refuse, to prove the checks find it. Only in this test's transaction. */
    private function bypassingGuards(callable $write): void
    {
        DB::transaction(function () use ($write) {
            DB::statement('SET LOCAL session_replication_role = replica');
            $write();
        });
    }

    /** @return list<string> */
    private function checks(): array
    {
        return collect(app(Reconciliation::class)->find())->pluck('check')->unique()->sort()->values()->all();
    }

    public function test_clean_books_have_no_findings(): void
    {
        $this->paid();
        app(CreditLedger::class)->use($this->person, 10, 'Used on a test service', 'test', 's-1', Str::random(20));
        $this->assertSame([], $this->checks());
    }

    public function test_a_success_without_credits_and_a_stuck_delivery_are_found_after_the_grace_time(): void
    {
        config(['payments.fulfillers.credit_purchase' => BrokenFulfiller::class]);
        $payment = $this->paid();
        $this->assertSame([], $this->checks(), 'within the grace time');

        $this->travel(Reconciliation::GRACE_MINUTES + 1)->minutes();
        $this->assertSame(['paid_without_credits', 'undelivered_outbox'], $this->checks());
        $this->assertSame($payment->reference, collect(app(Reconciliation::class)->find())->firstWhere('check', 'paid_without_credits')['subject_reference']);
    }

    public function test_flagged_late_success_stale_pending_and_shortfall_are_found(): void
    {
        app(PaymentLedger::class)->verify($this->start('wrong_amount'));

        // A late success after expiry: the provider took the money, YTP issued nothing.
        $late = $this->start('late_success');
        $this->travel(31)->minutes();
        Artisan::call('ytp:expire-payments');
        app(PaymentGateway::class)->verify($late->provider_reference);
        $callback = app(PaymentGateway::class)->paymentCallback($late->provider_reference);
        $server = collect($callback['headers'])->mapWithKeys(fn ($v, $k) => ['HTTP_'.strtoupper(str_replace('-', '_', $k)) => $v])->all();
        $this->call('POST', '/api/v1/payments/callbacks/fake', [], [], [], $server + ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'], $callback['body']);

        $paid = $this->paid();
        app(CreditLedger::class)->use($this->person, 30, 'Used on a test service', 'test', 's-2', Str::random(20));
        app(PaymentRefunds::class)->recordProviderReversal($paid, 'Chargeback notice from the bank.', $this->officer);

        $this->start('timeout');
        $this->travel(Reconciliation::GRACE_MINUTES + 31)->minutes();

        $checks = $this->checks();
        foreach (['flagged_payment', 'late_success_ignored', 'reversal_shortfall', 'pending_past_expiry'] as $check) {
            $this->assertContains($check, $checks);
        }
    }

    public function test_ledger_corruption_is_found(): void
    {
        $paid = $this->paid();
        $account = DB::table('credit_accounts')->where('user_id', $this->person->id)->value('id');
        $this->bypassingGuards(fn () => DB::table('credit_accounts')->where('id', $account)->update(['balance' => 999]));
        $this->bypassingGuards(fn () => DB::table('payments')->where('id', $paid->id)->update(['status' => 'failed', 'failed_at' => now(), 'succeeded_at' => null]));

        $checks = $this->checks();
        foreach (['balance_mismatch', 'books_unbalanced', 'credits_without_payment'] as $check) {
            $this->assertContains($check, $checks);
        }
    }

    public function test_runs_store_findings_clear_them_and_staff_resolve_with_a_note(): void
    {
        app(PaymentLedger::class)->verify($this->start('wrong_amount'));
        $this->actingAs($this->officer)->postJson('/api/v1/admin/finance/reconciliation/run')->assertOk()->assertJsonPath('data.new', 1);
        $this->postJson('/api/v1/admin/finance/reconciliation/run')->assertOk()->assertJsonPath('data.new', 0)->assertJsonPath('data.open', 1);
        $list = $this->getJson('/api/v1/admin/finance/reconciliation')->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.check', 'flagged_payment');
        $id = $list->json('data.0.id');

        $this->postJson("/api/v1/admin/finance/reconciliation/findings/{$id}/resolve", ['note' => 'short'])->assertStatus(422);
        $this->postJson("/api/v1/admin/finance/reconciliation/findings/{$id}/resolve", ['note' => 'Provider confirmed the correct amount.'])->assertOk()->assertJsonPath('data.status', 'resolved');
        $this->postJson("/api/v1/admin/finance/reconciliation/findings/{$id}/resolve", ['note' => 'Provider confirmed the correct amount.'])->assertStatus(422);
        $this->assertSame(2, AuditLog::where('action', 'finance.reconciliation_run')->count());
        $this->assertSame(1, AuditLog::where('action', 'finance.finding_resolved')->count());

        // Still found, so a new run opens it again as a new finding; once fixed it is cleared.
        $this->artisan('ytp:finance-reconcile')->expectsOutputToContain('Open findings: 1 (new 1, cleared 0).')->assertSuccessful();
        $this->bypassingGuards(fn () => DB::table('payments')->whereNotNull('flagged_at')->update(['status' => 'failed', 'failed_at' => now(), 'succeeded_at' => null]));
        $this->artisan('ytp:finance-reconcile')->expectsOutputToContain('cleared 1')->assertSuccessful();
        $this->assertSame(1, ReconciliationFinding::where('status', 'cleared')->count());
    }

    public function test_findings_cannot_be_rewritten_or_deleted(): void
    {
        app(PaymentLedger::class)->verify($this->start('wrong_amount'));
        $run = app(Reconciliation::class)->run();
        $finding = ReconciliationFinding::firstOrFail();
        app(Reconciliation::class)->resolve($this->officer, $finding->id, 'Provider confirmed the correct amount.');

        foreach ([
            'reopened' => fn () => DB::table('reconciliation_findings')->where('id', $finding->id)->update(['status' => 'open', 'closed_at' => null]),
            'note changed' => fn () => DB::table('reconciliation_findings')->where('id', $finding->id)->update(['resolution_note' => 'Something else entirely.']),
            'deleted' => fn () => DB::table('reconciliation_findings')->where('id', $finding->id)->delete(),
            'resolved without note' => fn () => DB::table('reconciliation_findings')->insert(['id' => (string) Str::uuid(), 'check' => 'x', 'subject_type' => 'y', 'subject_id' => 'z', 'status' => 'resolved', 'closed_at' => now(), 'first_run_id' => $run->id, 'last_run_id' => $run->id, 'first_seen_at' => now(), 'last_seen_at' => now()]),
        ] as $why => $statement) {
            try {
                DB::transaction($statement);
                $this->fail("Accepted: {$why}");
            } catch (QueryException) {
                $this->addToAssertionCount(1);
            }
        }
    }
}
