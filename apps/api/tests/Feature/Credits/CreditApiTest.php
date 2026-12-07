<?php

namespace Tests\Feature\Credits;

use App\Modules\Credits\Http\Controllers\CreditPurchaseController;
use App\Modules\Credits\Services\CreditLedger;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\Feature\Identity\IdentityTestCase;

/** M4.3 (M4_PLAN §M4.3, F1, F10, D-119): the person's own balance and history, read only. */
class CreditApiTest extends IdentityTestCase
{
    public function test_a_person_sees_only_their_own_balance_and_history(): void
    {
        $me = $this->user('youth');
        $other = $this->user('employer');
        $ledger = app(CreditLedger::class);
        $ledger->purchase($me, 50, 'Bought 50 credits', (string) Str::uuid(), 'k-'.Str::random(12));
        $ledger->use($me, 20, 'Used for a service', 'service', 's1', 'k-'.Str::random(12));
        $ledger->purchase($other, 999, 'Other person', (string) Str::uuid(), 'k-'.Str::random(12));

        $response = $this->actingAs($me)->getJson('/api/v1/me/credits')->assertOk()
            ->assertJsonPath('data.balance', 30)
            ->assertJsonPath('data.history.0.type', 'use')
            ->assertJsonPath('data.history.0.amount', -20)
            ->assertJsonPath('data.history.0.balance_after', 30)
            ->assertJsonPath('data.history.1.type', 'purchase')
            ->assertJsonPath('meta.total', 2);
        $this->assertStringContainsString('non-refundable', $response->json('data.about'));
        $this->assertStringContainsString('not money', $response->json('data.about'));
    }

    public function test_a_new_person_has_zero_and_no_history(): void
    {
        $this->actingAs($this->user('youth'))->getJson('/api/v1/me/credits')->assertOk()
            ->assertJsonPath('data.balance', 0)->assertJsonPath('data.history', []);
    }

    public function test_no_route_can_change_a_balance_and_the_route_needs_sign_in_and_the_switch(): void
    {
        $writes = collect(Route::getRoutes()->getRoutes())
            // Staff routes (admin/finance) change balances only through two-person approval (M4.5, D-121).
            ->filter(fn ($r) => str_contains($r->uri(), 'credit') && ! str_starts_with($r->uri(), 'api/v1/admin/finance/') && array_diff($r->methods(), ['GET', 'HEAD']) !== []);
        // M4.4: the only write is starting a purchase, which creates a payment; credits are issued
        // only after the provider confirms it (outbox), never by a request.
        $this->assertSame(['api/v1/me/credits/purchases'], $writes->map(fn ($r) => $r->uri())->values()->all());
        $this->assertSame(CreditPurchaseController::class.'@store', $writes->first()->getActionName());

        $this->getJson('/api/v1/me/credits')->assertUnauthorized();
        config(['payments.user_features' => false]);
        $this->actingAs($this->user('youth'))->getJson('/api/v1/me/credits')->assertNotFound();
    }

    public function test_the_signed_in_user_says_whether_the_payment_screens_are_on(): void
    {
        $user = $this->user('youth');
        $this->actingAs($user)->getJson('/api/v1/me')->assertOk()->assertJsonPath('user.features.payments', true);
        config(['payments.user_features' => false]);
        $this->actingAs($user)->getJson('/api/v1/me')->assertOk()->assertJsonPath('user.features.payments', false);
    }
}
