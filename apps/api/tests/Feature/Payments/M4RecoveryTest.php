<?php

namespace Tests\Feature\Payments;

use App\Models\User;
use App\Modules\Credits\Models\CreditJournal;
use App\Modules\Credits\Services\CreditLedger;
use App\Modules\Finance\Models\ReconciliationFinding;
use App\Modules\Finance\Services\Reconciliation;
use App\Modules\Payments\Jobs\FulfilPayment;
use App\Modules\Payments\Models\Payment;
use App\Modules\Payments\Models\PaymentEvent;
use App\Modules\Payments\Models\PaymentOutbox;
use App\Modules\Payments\Services\PaymentLedger;
use App\Modules\Payments\Support\PaymentStatus;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\Feature\Identity\IdentityTestCase;

/**
 * M4.7 recovery (M4_PLAN §M4.7, D-123): what happens when part of the work fails.
 *  - The worker stops between the payment's success and the credits: the success and its outbox row
 *    are kept; reconciliation reports it; the sweep delivers once; the finding clears.
 *  - The database fails while a success is being recorded: nothing is half-written, and checking
 *    again later records it properly.
 *  - Repeated verification records one success, one delivery and one purchase.
 * Simultaneous spends and confirmations from separate connections are in the concurrency group.
 */
class M4RecoveryTest extends IdentityTestCase
{
    private User $person;

    protected function setUp(): void
    {
        parent::setUp();
        Artisan::call('ytp:credit-packages-test');
        $this->person = $this->user('youth');
    }

    private function start(): Payment
    {
        $id = $this->actingAs($this->person)->postJson('/api/v1/me/credits/purchases', [
            'package' => 'test-50', 'country' => 'ZM', 'accept_terms' => true, 'idempotency_key' => Str::random(24), 'scenario' => 'succeed',
        ])->assertCreated()->json('data.id');

        return Payment::findOrFail($id);
    }

    private function balance(): int
    {
        return app(CreditLedger::class)->balance($this->person);
    }

    public function test_a_stopped_worker_loses_nothing_and_reconciliation_and_the_sweep_recover(): void
    {
        Queue::fake();   // the worker is down: the delivery job is queued but never runs
        $payment = app(PaymentLedger::class)->verify($this->start());
        $this->assertSame(PaymentStatus::Succeeded, $payment->status);
        Queue::assertPushed(FulfilPayment::class, 1);
        $this->assertSame(0, $this->balance());
        $this->assertNull(PaymentOutbox::where('payment_id', $payment->id)->value('processed_at'));

        $this->travel(Reconciliation::GRACE_MINUTES + 1)->minutes();
        app(Reconciliation::class)->run();
        $this->assertEqualsCanonicalizing(['paid_without_credits', 'undelivered_outbox'], ReconciliationFinding::where('status', 'open')->pluck('check')->all());

        $this->artisan('ytp:payments-fulfil')->expectsOutputToContain('Fulfilled 1 payment(s).')->assertSuccessful();
        $this->artisan('ytp:payments-fulfil')->expectsOutputToContain('Fulfilled 0 payment(s).')->assertSuccessful();
        $this->assertSame(50, $this->balance());

        $run = app(Reconciliation::class)->run();
        $this->assertSame([0, 2], [$run->open_findings, $run->cleared_findings]);
    }

    public function test_a_database_failure_while_recording_a_success_leaves_nothing_half_written(): void
    {
        $payment = $this->start();
        PaymentOutbox::creating(fn () => throw new RuntimeException('database connection lost'));
        try {
            app(PaymentLedger::class)->verify($payment);
            $this->fail('The failure was swallowed.');
        } catch (RuntimeException $e) {
            $this->assertSame('database connection lost', $e->getMessage());
        }
        // The success, its event and its outbox row were written together, so none of them stayed.
        $this->assertSame(PaymentStatus::Pending, $payment->refresh()->status);
        $this->assertSame(0, PaymentEvent::where('payment_id', $payment->id)->where('to_status', 'succeeded')->count());
        $this->assertSame(0, PaymentOutbox::where('payment_id', $payment->id)->count());
        $this->assertSame(0, $this->balance());

        PaymentOutbox::flushEventListeners();
        PaymentOutbox::boot();
        $this->assertSame(PaymentStatus::Succeeded, app(PaymentLedger::class)->verify($payment)->status);
        $this->assertSame(50, $this->balance());
    }

    public function test_repeated_verification_records_one_success_one_delivery_and_one_purchase(): void
    {
        $payment = $this->start();
        foreach (range(1, 5) as $i) {
            app(PaymentLedger::class)->verify($payment->refresh());
            $this->actingAs($this->person)->postJson("/api/v1/me/payments/{$payment->id}/verify")->assertOk();
        }
        $this->assertSame(1, PaymentEvent::where('payment_id', $payment->id)->where('to_status', 'succeeded')->count());
        $this->assertSame(1, PaymentEvent::where('payment_id', $payment->id)->where('type', PaymentEvent::FULFILLED)->count());
        $this->assertSame(1, PaymentOutbox::where('payment_id', $payment->id)->count());
        $this->assertSame(1, CreditJournal::where('source_id', $payment->id)->count());
        $this->assertSame(50, $this->balance());
    }
}
