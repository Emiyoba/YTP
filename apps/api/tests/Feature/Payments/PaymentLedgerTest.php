<?php

namespace Tests\Feature\Payments;

use App\Models\User;
use App\Modules\Payments\Gateway\PaymentGateway;
use App\Modules\Payments\Gateway\PaymentRequest;
use App\Modules\Payments\Gateways\Fake\FakeGateway;
use App\Modules\Payments\Models\Payment;
use App\Modules\Payments\Models\PaymentEvent;
use App\Modules\Payments\Services\PaymentConflict;
use App\Modules\Payments\Services\PaymentLedger;
use App\Modules\Payments\Support\Money;
use App\Modules\Payments\Support\PaymentStatus;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Str;
use Tests\Feature\Identity\IdentityTestCase;

/** M4.2 (M4_PLAN §M4.2, D-118): the payments ledger with the test gateway. */
class PaymentLedgerTest extends IdentityTestCase
{
    private User $person;

    private PaymentLedger $ledger;

    protected function setUp(): void
    {
        parent::setUp();
        $this->person = $this->user('youth');
        $this->ledger = app(PaymentLedger::class);
    }

    private function start(string $scenario = 'succeed', ?string $key = null, int $amount = 5000, string $currency = 'ZMW', ?User $user = null): Payment
    {
        return $this->ledger->start($user ?? $this->person, Payment::CREDIT_PURCHASE, new Money($amount, $currency), $key ?? Str::random(20), ['package' => 'test-50'], ['scenario' => $scenario]);
    }

    private function gateway(): FakeGateway
    {
        return app(PaymentGateway::class);
    }

    /** @return list<string> */
    private function types(Payment $p): array
    {
        return $p->events()->pluck('type')->all();
    }

    private function sendCallback(array $callback, string $provider = 'fake')
    {
        $server = collect($callback['headers'])->mapWithKeys(fn ($v, $k) => ['HTTP_'.strtoupper(str_replace('-', '_', $k)) => $v])->all();

        return $this->call('POST', "/api/v1/payments/callbacks/{$provider}", [], [], [], $server + ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'], $callback['body']);
    }

    public function test_a_payment_starts_pending_with_a_reference_and_its_history(): void
    {
        $p = $this->start();

        $this->assertSame(PaymentStatus::Pending, $p->status);
        $this->assertMatchesRegularExpression('/^YTP-PAY-\d{4}-\d{6}$/', $p->reference);
        $this->assertSame('fake', $p->provider);
        $this->assertSame('FAKE-'.$p->id, $p->provider_reference);
        $this->assertSame(['package' => 'test-50'], $p->details);
        $this->assertEqualsWithDelta(now()->addMinutes(30)->timestamp, $p->expires_at->timestamp, 5);
        $this->assertSame([PaymentEvent::INITIATED, PaymentEvent::GATEWAY_RESPONSE], $this->types($p));
        $this->assertSame($this->person->id, $p->events()->first()->actor_id);
    }

    public function test_the_same_key_returns_the_same_payment_and_a_reused_key_for_something_else_is_refused(): void
    {
        $first = $this->start('succeed', 'key-0000001');
        $again = $this->start('fail', 'key-0000001');
        $this->assertSame($first->id, $again->id);
        $this->assertSame(1, Payment::count());
        // The second call did not reach the provider again.
        $this->assertSame(1, $first->events()->where('type', PaymentEvent::GATEWAY_RESPONSE)->count());

        $other = $this->start('succeed', 'key-0000001', user: $this->user('youth'));
        $this->assertNotSame($first->id, $other->id);

        $this->expectException(PaymentConflict::class);
        $this->start('succeed', 'key-0000001', 9999);
    }

    public function test_a_verified_success_settles_once(): void
    {
        $p = $this->start();
        $p = $this->ledger->verify($p, $this->person->id);
        $this->assertSame(PaymentStatus::Succeeded, $p->status);
        $this->assertNotNull($p->succeeded_at);

        // Verifying again, and a callback, change nothing.
        $this->ledger->verify($p);
        $this->sendCallback($this->gateway()->paymentCallback($p->provider_reference, 'evt_after'))->assertOk()->assertJson(['outcome' => 'ignored']);
        $this->assertSame(1, $p->events()->where('type', PaymentEvent::STATUS_CHANGED)->count());
        $this->assertSame(0, $p->events()->where('type', PaymentEvent::IGNORED)->count());
    }

    public function test_failures_cancellations_and_provider_expiry_are_recorded_with_their_reason(): void
    {
        foreach (['fail' => [PaymentStatus::Failed, 'declined', 'failed_at'], 'cancel' => [PaymentStatus::Cancelled, 'cancelled', 'cancelled_at'], 'expire' => [PaymentStatus::Expired, 'expired', 'expired_at']] as $scenario => [$status, $code, $column]) {
            $p = $this->ledger->verify($this->start($scenario));
            $this->assertSame($status, $p->status, $scenario);
            $this->assertSame($code, $p->error_code, $scenario);
            $this->assertNotNull($p->{$column}, $scenario);
            $this->assertSame($status->value, $p->events()->where('type', PaymentEvent::STATUS_CHANGED)->value('to_status'));
        }
    }

    public function test_a_timeout_stays_pending_until_verification_finds_the_outcome(): void
    {
        $p = $this->start('timeout');
        $this->assertSame(PaymentStatus::Pending, $p->status);
        $this->assertTrue($p->events()->where('type', PaymentEvent::GATEWAY_RESPONSE)->first()->data['uncertain']);
        $this->assertSame(PaymentStatus::Succeeded, $this->ledger->verify($p)->status);
    }

    public function test_a_provider_refusal_fails_the_payment_without_taking_money(): void
    {
        $p = $this->start('no_such_scenario');
        $this->assertSame(PaymentStatus::Failed, $p->status);
        $this->assertSame('unknown_scenario', $p->error_code);
        $this->assertNull($p->provider_reference);
        $this->assertSame([PaymentEvent::INITIATED, PaymentEvent::GATEWAY_ERROR, PaymentEvent::STATUS_CHANGED], $this->types($p));
    }

    public function test_a_wrong_amount_or_currency_flags_the_payment_and_never_succeeds(): void
    {
        foreach (['wrong_amount' => 'amount_mismatch', 'wrong_currency' => 'currency_mismatch'] as $scenario => $reason) {
            $p = $this->ledger->verify($this->start($scenario));
            $this->assertSame(PaymentStatus::Pending, $p->status, $scenario);
            $this->assertSame($reason, $p->flag_reason);
            $this->assertNotNull($p->flagged_at);
            // Asking again, or a callback with the same answer, never turns it into a success.
            $p = $this->ledger->verify($p);
            $this->sendCallback($this->gateway()->paymentCallback($p->provider_reference))->assertOk()->assertJson(['outcome' => 'flagged']);
            $this->assertSame(PaymentStatus::Pending, $p->fresh()->status);
            $this->assertSame(1, $p->events()->where('type', PaymentEvent::FLAGGED)->count());
        }

        // Flagged payments are left for staff: expiry skips them.
        $this->travel(31)->minutes();
        Artisan::call('ytp:expire-payments');
        $this->assertSame(2, Payment::where('status', 'pending')->whereNotNull('flagged_at')->count());
    }

    public function test_expiry_verifies_once_more_and_a_late_success_after_expiry_changes_nothing(): void
    {
        $settles = $this->start('succeed');
        $late = $this->start('late_success');
        $fresh = $this->start('pending');

        $this->travel(31)->minutes();
        $fresh2 = $this->start('pending');
        $this->assertSame(0, Artisan::call('ytp:expire-payments'));
        $this->assertStringContainsString('Expired 2 payment(s).', Artisan::output());

        $this->assertSame(PaymentStatus::Succeeded, $settles->fresh()->status, 'the last verification found the success');
        $this->assertSame(PaymentStatus::Expired, $late->fresh()->status);
        $this->assertSame('expired_unconfirmed', $late->fresh()->error_code);
        $this->assertSame(PaymentStatus::Expired, $fresh->fresh()->status);
        $this->assertSame(PaymentStatus::Pending, $fresh2->fresh()->status, 'not yet due');

        // The provider later confirms the expired payment: recorded for reconciliation, nothing changes.
        $this->gateway()->verify($late->provider_reference);
        $this->sendCallback($this->gateway()->paymentCallback($late->provider_reference, 'evt_late'))->assertOk()->assertJson(['outcome' => 'ignored']);
        $ignored = $late->events()->where('type', PaymentEvent::IGNORED)->first();
        $this->assertTrue($ignored->data['late_success']);
        $this->assertSame('already_expired', $ignored->data['reason']);
        $this->assertSame(PaymentStatus::Expired, $late->fresh()->status);
    }

    public function test_callbacks_are_applied_once_and_refused_when_not_authentic(): void
    {
        $p = $this->start('succeed');
        $callback = $this->gateway()->paymentCallback($p->provider_reference, 'evt_1');

        $this->sendCallback($callback)->assertOk()->assertJson(['received' => true, 'outcome' => 'applied']);
        $this->assertSame(PaymentStatus::Succeeded, $p->fresh()->status);
        $this->sendCallback($callback)->assertOk()->assertJson(['outcome' => 'duplicate']);
        $this->assertSame(1, PaymentEvent::where('provider_event_id', 'evt_1')->count());

        $tampered = ['body' => str_replace('"succeeded"', '"failed"', $callback['body']), 'headers' => $callback['headers']];
        $this->sendCallback($tampered)->assertStatus(400)->assertExactJson(['message' => 'The callback was refused.']);
        $this->sendCallback(['body' => $callback['body'], 'headers' => []])->assertStatus(400);
        $this->sendCallback($callback, 'mtn')->assertNotFound();

        // A callback for a payment YTP does not know is accepted and ignored.
        $other = $this->gateway()->initiate(new PaymentRequest((string) Str::uuid(), 'YTP-PAY-2026-999999', new Money(100, 'ZMW'), 'credit_purchase'));
        $this->sendCallback($this->gateway()->paymentCallback($other->providerReference))->assertOk()->assertJson(['outcome' => 'unknown']);
        $this->assertSame(1, PaymentEvent::where('type', PaymentEvent::STATUS_CHANGED)->count());
    }

    public function test_repeated_and_mixed_confirmations_settle_a_payment_exactly_once(): void
    {
        $p = $this->start('succeed');
        for ($i = 0; $i < 3; $i++) {
            $this->ledger->verify($p);
            $this->sendCallback($this->gateway()->paymentCallback($p->provider_reference, "evt_{$i}"))->assertOk();
            $this->sendCallback($this->gateway()->paymentCallback($p->provider_reference, "evt_{$i}"))->assertOk()->assertJson(['outcome' => 'duplicate']);
        }
        $this->assertSame(1, $p->events()->where('type', PaymentEvent::STATUS_CHANGED)->count());
        $this->assertSame(3, $p->events()->where('type', PaymentEvent::CALLBACK)->count());
    }
}
