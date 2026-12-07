<?php

namespace Tests\Feature\Credits;

use App\Models\User;
use App\Modules\Credits\Models\CreditJournal;
use App\Modules\Credits\Models\CreditPackage;
use App\Modules\Credits\Services\CreditLedger;
use App\Modules\Credits\Services\CreditPrices;
use App\Modules\Credits\Services\CreditPurchaseFulfiller;
use App\Modules\Payments\Fulfilment\PaymentFulfiller;
use App\Modules\Payments\Fulfilment\PaymentFulfilment;
use App\Modules\Payments\Models\Payment;
use App\Modules\Payments\Models\PaymentEvent;
use App\Modules\Payments\Models\PaymentOutbox;
use App\Modules\Payments\Services\PaymentLedger;
use App\Modules\Payments\Support\Money;
use App\Modules\Payments\Support\PaymentStatus;
use App\Modules\Talent\Models\Province;
use App\Modules\Talent\Models\TalentProfile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Identity\IdentityTestCase;

/** M4.4 buying credits (D-120; F2, F3): packages, currency rule, the purchase API and fulfilment. */
class CreditPurchaseTest extends IdentityTestCase
{
    private User $person;

    protected function setUp(): void
    {
        parent::setUp();
        $this->person = $this->user('youth');
        Artisan::call('ytp:credit-packages-test');
    }

    private function buy(array $overrides = [], ?User $as = null)
    {
        return $this->actingAs($as ?? $this->person)->postJson('/api/v1/me/credits/purchases', $overrides + [
            'package' => 'test-50', 'country' => 'ZM', 'accept_terms' => true, 'idempotency_key' => Str::random(24), 'scenario' => 'succeed',
        ]);
    }

    private function balance(?User $user = null): int
    {
        return app(CreditLedger::class)->balance($user ?? $this->person);
    }

    public function test_zambia_pays_in_kwacha_and_everywhere_else_in_dollars_at_fixed_prices(): void
    {
        $this->assertSame('ZMW', CreditPrices::currencyFor('zm'));
        $this->assertSame('USD', CreditPrices::currencyFor('ZA'));

        $zm = $this->actingAs($this->person)->getJson('/api/v1/credits/packages?country=ZM')->assertOk();
        $zm->assertJsonPath('currency', 'ZMW')->assertJsonPath('packages.0.code', 'test-50')
            ->assertJsonPath('packages.0.price.amount', 5000)->assertJsonPath('packages.0.price.display', 'K50.00');
        $this->getJson('/api/v1/credits/packages?country=KE')->assertOk()
            ->assertJsonPath('currency', 'USD')->assertJsonPath('packages.0.price.amount', 300)->assertJsonPath('packages.1.price.amount', 600);
        $this->getJson('/api/v1/credits/packages?country=XX')->assertStatus(422)->assertJsonValidationErrors('country');

        // Without a country, packages are listed without a price until the person chooses one.
        $none = $this->getJson('/api/v1/credits/packages')->assertOk()->assertJsonPath('currency', null)->assertJsonPath('packages.0.price', null);
        $this->assertStringContainsString('non-refundable', str_replace('cannot be refunded', 'non-refundable', $none->json('about')));
    }

    public function test_the_country_is_only_suggested_from_the_profile_or_a_trusted_header(): void
    {
        $this->actingAs($this->person)->getJson('/api/v1/credits/packages', ['CF-IPCountry' => 'ZM'])->assertJsonPath('suggested_country', null);
        config(['payments.trust_country_header' => true]);
        $this->getJson('/api/v1/credits/packages', ['CF-IPCountry' => 'KE'])->assertJsonPath('suggested_country', 'KE')->assertJsonPath('currency', 'USD');
        // The person's own choice wins over the suggestion.
        $this->getJson('/api/v1/credits/packages?country=ZM', ['CF-IPCountry' => 'KE'])->assertJsonPath('suggested_country', 'KE')->assertJsonPath('currency', 'ZMW');

        TalentProfile::forceCreate(['user_id' => $this->person->id, 'category' => 'graduate', 'availability' => 'immediately', 'province_id' => Province::value('id')]);
        $this->getJson('/api/v1/credits/packages', ['CF-IPCountry' => 'KE'])->assertJsonPath('suggested_country', 'ZM');
    }

    public function test_a_successful_purchase_issues_the_credits_once_at_the_price_from_the_database(): void
    {
        $key = Str::random(24);
        $r = $this->buy(['idempotency_key' => $key, 'amount' => 1, 'currency' => 'USD'])->assertCreated();
        $payment = Payment::findOrFail($r->json('data.id'));
        $this->assertSame([5000, 'ZMW'], [$payment->amount, $payment->currency]);
        $this->assertEquals(['package_code' => 'test-50', 'package_name' => 'Test pack: 50 credits', 'credits' => 50, 'price_id' => CreditPackage::where('code', 'test-50')->first()->currentPrice('ZMW')->id, 'billing_country' => 'ZM'], $payment->details);

        app(PaymentLedger::class)->verify($payment);
        $this->assertSame(PaymentStatus::Succeeded, $payment->refresh()->status);
        $this->assertSame(50, $this->balance());
        $this->assertSame('credits_issued', PaymentOutbox::where('payment_id', $payment->id)->value('outcome'));
        $this->assertContains(PaymentEvent::FULFILLED, $payment->events()->pluck('type')->all());

        // The same request again returns the same payment; verifying or sweeping again issues nothing more.
        $this->buy(['idempotency_key' => $key])->assertOk()->assertJsonPath('data.id', $payment->id);
        app(PaymentLedger::class)->verify($payment);
        $this->assertSame(0, app(PaymentFulfilment::class)->sweep());
        $this->assertSame(50, $this->balance());
        $this->assertSame(1, CreditJournal::where('source_id', $payment->id)->count());

        // Same key, different package: refused.
        $this->buy(['idempotency_key' => $key, 'package' => 'test-120'])->assertStatus(409);
    }

    public function test_failed_or_flagged_payments_issue_nothing(): void
    {
        foreach (['fail', 'cancel', 'wrong_amount', 'wrong_currency'] as $scenario) {
            $payment = Payment::findOrFail($this->buy(['scenario' => $scenario])->assertCreated()->json('data.id'));
            app(PaymentLedger::class)->verify($payment);
            $this->assertNotSame(PaymentStatus::Succeeded, $payment->refresh()->status, $scenario);
        }
        $this->assertSame(0, $this->balance());
        $this->assertSame(0, PaymentOutbox::count());
    }

    public function test_a_failed_delivery_is_kept_and_delivered_later_by_the_sweep(): void
    {
        config(['payments.fulfillers.credit_purchase' => BrokenFulfiller::class]);
        $payment = Payment::findOrFail($this->buy()->json('data.id'));
        app(PaymentLedger::class)->verify($payment);
        $row = PaymentOutbox::where('payment_id', $payment->id)->firstOrFail();
        $this->assertNull($row->processed_at);
        $this->assertSame(1, $row->attempts);
        $this->assertStringContainsString('provider down', $row->last_error);
        $this->assertSame(0, $this->balance());

        config(['payments.fulfillers.credit_purchase' => CreditPurchaseFulfiller::class]);
        $this->artisan('ytp:payments-fulfil')->expectsOutputToContain('Fulfilled 1 payment(s).')->assertSuccessful();
        $this->assertSame(50, $this->balance());
        $this->assertSame(2, $row->refresh()->attempts);
        $this->assertNull($row->last_error);
    }

    public function test_the_request_is_validated_and_the_price_never_comes_from_the_request(): void
    {
        $this->buy(['accept_terms' => false])->assertStatus(422)->assertJsonValidationErrors('accept_terms');
        $this->buy(['package' => 'nope'])->assertStatus(422)->assertJsonValidationErrors('package');
        $this->buy(['country' => 'XX'])->assertStatus(422)->assertJsonValidationErrors('country');
        $this->buy(['idempotency_key' => 'short'])->assertStatus(422)->assertJsonValidationErrors('idempotency_key');
        CreditPackage::where('code', 'test-50')->update(['active' => false]);
        $this->buy()->assertStatus(422)->assertJsonValidationErrors('package');
        $this->assertSame(0, Payment::count());

        // Outside the local and testing environments a scenario is refused.
        config(['payments.gateway' => 'other']);
        $this->buy(['package' => 'test-120'])->assertStatus(422)->assertJsonValidationErrors('scenario');
    }

    public function test_purchases_need_a_verified_active_account_and_the_feature_switch(): void
    {
        $this->postJson('/api/v1/me/credits/purchases', [])->assertUnauthorized();
        config(['payments.user_features' => false]);
        $this->buy()->assertNotFound();
        $this->actingAs($this->person)->getJson('/api/v1/credits/packages')->assertNotFound();
    }

    public function test_a_new_price_ends_the_old_one_and_history_keeps_the_price_paid(): void
    {
        $package = CreditPackage::where('code', 'test-50')->firstOrFail();
        $old = $package->currentPrice('ZMW');
        $payment = Payment::findOrFail($this->buy()->json('data.id'));
        app(CreditPrices::class)->set($package, new Money(6000, 'ZMW'));

        $this->assertNotNull($old->refresh()->valid_until);
        $this->assertSame(6000, $package->currentPrice('ZMW')->amount);
        $this->assertSame(5000, $payment->refresh()->amount);
        $this->assertSame($old->id, $payment->details['price_id']);
        $this->assertSame(2, DB::table('credit_package_prices')->where('package_id', $package->id)->where('currency', 'ZMW')->count());
    }

    public function test_test_packages_are_refused_outside_local_and_testing(): void
    {
        $this->app['env'] = 'production';
        $this->artisan('ytp:credit-packages-test')->assertFailed();
    }
}

/** A fulfiller that always fails, standing in for a broken delivery. */
class BrokenFulfiller implements PaymentFulfiller
{
    public function fulfil(Payment $payment): string
    {
        throw new \RuntimeException('provider down');
    }

    public function takeBack(Payment $payment, string $reason, string $key): array
    {
        return ['journal_id' => null, 'reversed' => 0, 'shortfall' => 0];
    }
}
