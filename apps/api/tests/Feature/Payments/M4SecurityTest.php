<?php

namespace Tests\Feature\Payments;

use App\Models\User;
use App\Modules\Credits\Services\CreditLedger;
use App\Modules\Payments\Gateway\PaymentGateway;
use App\Modules\Payments\Models\Payment;
use App\Modules\Payments\Models\PaymentEvent;
use App\Modules\Payments\Services\PaymentLedger;
use App\Modules\Payments\Support\PaymentStatus;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Identity\IdentityTestCase;

/**
 * M4.7 (M4_PLAN §M4.7, D-123): the M4 security suite.
 *  - Permissions: every M4 route (read from the route table, so new routes are covered) refuses
 *    signed-out callers, and every finance route refuses people without its permission.
 *  - Ownership: another person's payment answers 404; a person sees only their own wallet.
 *  - The feature switch hides every person-facing route (F10).
 *  - Tampering: amounts, currency, prices and statuses sent in requests are ignored; forged,
 *    altered, stale, replayed and repeated callbacks change nothing.
 */
class M4SecurityTest extends IdentityTestCase
{
    private const M4_URIS = '#^api/v1/(me/payments|me/credits|credits/packages|admin/finance)#';

    private User $person;

    protected function setUp(): void
    {
        parent::setUp();
        Artisan::call('ytp:credit-packages-test');
        $this->person = $this->user('youth');
    }

    /** @return Collection<int, RoutingRoute> */
    private function m4Routes(): Collection
    {
        return collect(Route::getRoutes()->getRoutes())->filter(fn (RoutingRoute $r) => preg_match(self::M4_URIS, $r->uri()) === 1)->values();
    }

    private function path(RoutingRoute $route): string
    {
        return '/'.preg_replace_callback('/\{(\w+)\??\}/', fn ($m) => $m[1] === 'decision' ? 'approve' : (string) Str::uuid(), $route->uri());
    }

    private function hit(?User $user, RoutingRoute $route, string $path): TestResponse
    {
        $this->resetRateLimits();
        $this->freshRequestGuards();
        $this->flushSession();
        if ($user !== null) {
            $this->actingAsFresh($user);
        }

        return $this->json(collect($route->methods())->first(fn ($m) => $m !== 'HEAD'), $path, []);
    }

    /** @return list<string> */
    private function permissions(RoutingRoute $route): array
    {
        return collect($route->gatherMiddleware())->filter(fn ($m) => is_string($m) && str_starts_with($m, 'can:'))->map(fn ($m) => substr($m, 4))->values()->all();
    }

    private function paid(string $scenario = 'succeed', ?User $as = null): Payment
    {
        $id = $this->actingAs($as ?? $this->person)->postJson('/api/v1/me/credits/purchases', [
            'package' => 'test-50', 'country' => 'ZM', 'accept_terms' => true, 'idempotency_key' => Str::random(24), 'scenario' => $scenario,
        ])->assertCreated()->json('data.id');

        return app(PaymentLedger::class)->verify(Payment::findOrFail($id));
    }

    private function sendCallback(array $callback): TestResponse
    {
        $server = collect($callback['headers'])->mapWithKeys(fn ($v, $k) => ['HTTP_'.strtoupper(str_replace('-', '_', $k)) => $v])->all();

        return $this->call('POST', '/api/v1/payments/callbacks/fake', [], [], [], $server + ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'], $callback['body']);
    }

    public function test_every_m4_route_refuses_signed_out_callers_and_people_without_its_permission(): void
    {
        $routes = $this->m4Routes();
        $this->assertGreaterThanOrEqual(19, $routes->count(), 'The matrix reads the M4 routes from the route table');

        $youth = $this->user('youth');
        $staff = $this->user('iaz_staff');   // admin workspace, no finance permission
        $admin = $this->user('iaz_admin');   // high rank, still no finance permission
        $checked = 0;
        foreach ($routes as $route) {
            $path = $this->path($route);
            $name = implode('|', $route->methods()).' '.$route->uri();
            $this->assertSame(401, $this->hit(null, $route, $path)->status(), "{$name}: signed out");

            if (str_starts_with($route->uri(), 'api/v1/admin/finance')) {
                foreach ([$youth, $staff, $admin] as $outsider) {
                    $this->assertSame(403, $this->hit($outsider, $route, $path)->status(), "{$name}: without a finance permission");
                    $checked++;
                }
                // The route's own permission, or the controller's check: credit requests by kind, and the
                // package list (credits.prices.manage or credits.view_all, M4.8).
                $this->assertTrue($this->permissions($route) !== [] || str_contains($route->uri(), 'credit-requests') || $route->uri() === 'api/v1/admin/finance/packages', "{$name}: names its permission");
            }
        }
        $finance = $routes->filter(fn ($r) => str_starts_with($r->uri(), 'api/v1/admin/finance'))->count();
        $this->assertGreaterThanOrEqual(12, $finance);
        $this->assertSame(3 * $finance, $checked);
    }

    public function test_the_feature_switch_hides_every_person_facing_route(): void
    {
        config(['payments.user_features' => false]);
        foreach ($this->m4Routes()->reject(fn ($r) => str_starts_with($r->uri(), 'api/v1/admin/')) as $route) {
            $this->assertSame(404, $this->hit($this->person, $route, $this->path($route))->status(), $route->uri());
        }
    }

    public function test_another_persons_payment_and_wallet_are_out_of_reach(): void
    {
        $payment = $this->paid();
        $other = $this->user('youth');
        $this->actingAs($other)->getJson("/api/v1/me/payments/{$payment->id}")->assertNotFound();
        $this->actingAs($other)->postJson("/api/v1/me/payments/{$payment->id}/verify")->assertNotFound();
        $this->actingAs($other)->getJson('/api/v1/me/payments')->assertOk()->assertJsonCount(0, 'data');
        $this->actingAs($other)->getJson('/api/v1/me/credits')->assertOk()->assertJsonPath('data.balance', 0)->assertJsonPath('data.history', []);
        $this->actingAs($this->person)->getJson('/api/v1/me/credits')->assertOk()->assertJsonPath('data.balance', 50);
    }

    public function test_amounts_currency_prices_and_statuses_in_requests_are_ignored(): void
    {
        $id = $this->actingAs($this->person)->postJson('/api/v1/me/credits/purchases', [
            'package' => 'test-50', 'country' => 'ZM', 'accept_terms' => true, 'idempotency_key' => Str::random(24),
            'amount' => 1, 'currency' => 'USD', 'credits' => 100000, 'price_id' => (string) Str::uuid(), 'status' => 'succeeded', 'user_id' => $this->user('youth')->id,
        ])->assertCreated()->assertJsonPath('data.status', 'pending')->json('data.id');
        $p = Payment::findOrFail($id);
        $this->assertSame([5000, 'ZMW', 50, $this->person->id], [$p->amount, $p->currency, $p->details['credits'], $p->user_id]);

        // The verify endpoint takes no input; what it records comes from the provider.
        $this->actingAs($this->person)->postJson("/api/v1/me/payments/{$id}/verify", ['status' => 'failed', 'amount' => 1])->assertOk()->assertJsonPath('data.status', 'succeeded');
        $this->assertSame(50, app(CreditLedger::class)->balance($this->person));
    }

    public function test_forged_altered_stale_replayed_and_repeated_callbacks_change_nothing(): void
    {
        $id = $this->actingAs($this->person)->postJson('/api/v1/me/credits/purchases', [
            'package' => 'test-50', 'country' => 'ZM', 'accept_terms' => true, 'idempotency_key' => Str::random(24), 'scenario' => 'succeed',
        ])->json('data.id');
        $payment = Payment::findOrFail($id);
        $gateway = app(PaymentGateway::class);
        $callback = $gateway->paymentCallback($payment->provider_reference, 'evt_m47');

        // Forged signature, altered body under a valid signature, a stale signature, no signature.
        $forged = $callback;
        $forged['headers'] = collect($callback['headers'])->map(fn ($v) => preg_replace('/v1=[0-9a-f]{64}/', 'v1='.str_repeat('a', 64), $v))->all();
        $this->sendCallback($forged)->assertStatus(400);
        $altered = $callback;
        $altered['body'] = str_replace('"evt_m47"', '"evt_other"', $callback['body']);
        $this->sendCallback($altered)->assertStatus(400);
        $this->sendCallback($gateway->paymentCallback($payment->provider_reference, 'evt_old', now()->subMinutes(10)->getTimestamp()))->assertStatus(400);
        $this->sendCallback(['headers' => [], 'body' => $callback['body']])->assertStatus(400);
        $this->call('POST', '/api/v1/payments/callbacks/nope', [], [], [], ['CONTENT_TYPE' => 'application/json'], $callback['body'])->assertNotFound();
        $this->assertSame(PaymentStatus::Pending, $payment->refresh()->status);
        $this->assertSame(0, PaymentEvent::where('payment_id', $payment->id)->where('type', PaymentEvent::CALLBACK)->count());

        // The genuine callback is applied once; replaying it changes nothing.
        $this->sendCallback($callback)->assertOk();
        $this->sendCallback($callback)->assertOk();
        $this->assertSame(1, PaymentEvent::where('payment_id', $payment->id)->where('provider_event_id', 'evt_m47')->count());
        $this->assertSame(1, PaymentEvent::where('payment_id', $payment->id)->where('to_status', PaymentStatus::Succeeded->value)->count());
    }

    public function test_the_personal_data_download_includes_own_payments_and_credits_without_secrets(): void
    {
        $mine = $this->paid();
        $theirs = $this->paid('succeed', $this->user('youth'));
        $export = $this->actingAs($this->person)->getJson('/api/v1/me/data-export')->assertOk()->json();

        $this->assertCount(1, $export['payments']);
        $this->assertSame([$mine->reference, 'K50.00', 'succeeded', 50, 'ZM'], [
            $export['payments'][0]['reference'], $export['payments'][0]['amount'], $export['payments'][0]['status'],
            $export['payments'][0]['credits'], $export['payments'][0]['billing_country'],
        ]);
        $this->assertSame(50, $export['credits']['balance']);
        $this->assertSame([['purchase', 50, 50]], array_map(fn ($e) => [$e['type'], $e['credits'], $e['balance_after']], $export['credits']['history']));

        $json = json_encode($export);
        foreach ([$theirs->reference, $mine->idempotency_key, $mine->provider_reference, 'idempotency', 'provider_reference', 'payload'] as $secret) {
            $this->assertStringNotContainsString((string) $secret, $json);
        }
    }
}
