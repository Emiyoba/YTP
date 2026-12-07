<?php

namespace Tests\Feature\Payments;

use App\Models\User;
use App\Modules\Payments\Models\Payment;
use App\Modules\Payments\Services\PaymentLedger;
use App\Modules\Payments\Support\Money;
use Illuminate\Support\Str;
use Tests\Feature\Identity\IdentityTestCase;

/** M4.2 (M4_PLAN §M4.2, F10, D-118): the person's own payments over the API. */
class PaymentApiTest extends IdentityTestCase
{
    private function pay(User $user, string $scenario = 'pending'): Payment
    {
        return app(PaymentLedger::class)->start($user, Payment::CREDIT_PURCHASE, new Money(5000, 'ZMW'), Str::random(20), ['package' => 'test-50'], ['scenario' => $scenario]);
    }

    public function test_a_person_lists_and_opens_only_their_own_payments(): void
    {
        $me = $this->user('youth');
        $other = $this->user('employer');
        $mine = $this->pay($me);
        $this->pay($me, 'succeed');
        $theirs = $this->pay($other);

        $list = $this->actingAs($me)->getJson('/api/v1/me/payments')->assertOk();
        $this->assertCount(2, $list->json('data'));
        $this->assertSame(2, $list->json('meta.total'));
        $this->assertNotContains($theirs->id, array_column($list->json('data'), 'id'));

        $this->getJson("/api/v1/me/payments/{$mine->id}")->assertOk()
            ->assertJsonPath('data.reference', $mine->reference)
            ->assertJsonPath('data.display_amount', 'K50.00')
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.being_checked', true)
            ->assertJsonPath('data.history.0.what', 'started')
            ->assertJsonMissingPath('data.idempotency_key')
            ->assertJsonMissingPath('data.provider_reference');

        $this->getJson("/api/v1/me/payments/{$theirs->id}")->assertNotFound();
        $this->postJson("/api/v1/me/payments/{$theirs->id}/verify")->assertNotFound();
        $this->getJson('/api/v1/me/payments/'.Str::uuid())->assertNotFound();
    }

    public function test_check_again_settles_the_payment_and_shows_the_outcome(): void
    {
        $me = $this->user('youth');
        $payment = $this->pay($me, 'succeed');

        $this->actingAs($me)->postJson("/api/v1/me/payments/{$payment->id}/verify")->assertOk()
            ->assertJsonPath('data.status', 'succeeded')
            ->assertJsonPath('data.message', 'The payment was successful.')
            ->assertJsonPath('data.history.1.what', 'succeeded');
        $this->assertSame($me->id, $payment->events()->where('type', 'verification')->value('actor_id'));
    }

    public function test_a_flagged_payment_is_shown_as_still_being_checked(): void
    {
        $me = $this->user('youth');
        $payment = app(PaymentLedger::class)->verify($this->pay($me, 'wrong_amount'));
        $this->assertNotNull($payment->flagged_at);

        $this->actingAs($me)->getJson("/api/v1/me/payments/{$payment->id}")->assertOk()
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.message', 'The payment is being checked.')
            ->assertJsonMissingPath('data.flag_reason')
            ->assertJsonMissingPath('data.flagged_at');
    }

    public function test_signed_out_people_are_refused_and_switched_off_routes_do_not_exist(): void
    {
        $me = $this->user('youth');
        $payment = $this->pay($me);
        $this->getJson('/api/v1/me/payments')->assertUnauthorized();
        $this->postJson("/api/v1/me/payments/{$payment->id}/verify")->assertUnauthorized();

        config(['payments.user_features' => false]);
        // Signing in is checked first (Laravel's middleware priority), so signed-out callers still get 401.
        $this->getJson('/api/v1/me/payments')->assertUnauthorized();
        $this->actingAs($me)->getJson('/api/v1/me/payments')->assertNotFound();
        $this->getJson("/api/v1/me/payments/{$payment->id}")->assertNotFound();
        $this->postJson("/api/v1/me/payments/{$payment->id}/verify")->assertNotFound();
    }

    public function test_check_again_is_rate_limited(): void
    {
        $me = $this->user('youth');
        $payment = $this->pay($me);
        $this->actingAs($me);
        for ($i = 0; $i < 10; $i++) {
            $this->postJson("/api/v1/me/payments/{$payment->id}/verify")->assertOk();
        }
        $this->postJson("/api/v1/me/payments/{$payment->id}/verify")->assertStatus(429);
    }
}
