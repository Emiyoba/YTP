<?php

namespace Tests\Feature\Finance;

use App\Models\User;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Credits\Models\CreditPackage;
use App\Modules\Credits\Services\CreditLedger;
use App\Modules\Finance\Models\CreditPriceRequest;
use App\Modules\Payments\Models\Payment;
use App\Modules\Payments\Services\PaymentLedger;
use App\Modules\Payments\Support\PaymentStatus;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Identity\IdentityTestCase;

/** M4.8 packages and prices under two-person control (D-124; F7, P1–P6). */
class PriceRequestTest extends IdentityTestCase
{
    private const NOTE = 'Price list approved by the owner.';

    private User $officer;

    private User $second;

    private User $buyer;

    private CreditPackage $package;

    protected function setUp(): void
    {
        parent::setUp();
        Artisan::call('ytp:credit-packages-test');
        $this->officer = $this->user('finance_officer');
        $this->second = $this->user('finance_officer');
        $this->buyer = $this->user('youth');
        $this->package = CreditPackage::where('code', 'test-50')->sole();
    }

    private function propose(array $data, ?User $as = null): TestResponse
    {
        return $this->actingAs($as ?? $this->officer)->postJson('/api/v1/admin/finance/price-requests', $data + ['note' => self::NOTE]);
    }

    private function change(array $data, ?User $as = null): TestResponse
    {
        return $this->propose($data + ['kind' => 'change', 'package_id' => $this->package->id], $as);
    }

    private function decide(string $id, string $decision = 'approve', ?User $as = null): TestResponse
    {
        return $this->actingAs($as ?? $this->second)->postJson("/api/v1/admin/finance/price-requests/{$id}/{$decision}", ['note' => 'Checked against the price list.']);
    }

    /** @return array<string, mixed> the buyer's package list in kwacha, keyed by code */
    private function buyerSees(string $country = 'ZM'): array
    {
        return collect($this->actingAs($this->buyer)->getJson("/api/v1/credits/packages?country={$country}")->assertOk()->json('packages'))->keyBy('code')->all();
    }

    private function newPackage(array $overrides = []): array
    {
        return $overrides + ['kind' => 'new_package', 'code' => 'starter-30', 'name' => 'Starter: 30 credits', 'credits' => 30, 'zmw_amount' => 3500, 'usd_amount' => 200];
    }

    public function test_staff_see_every_package_with_current_prices_per_credit_and_history(): void
    {
        $this->actingAs($this->officer)->postJson("/api/v1/admin/finance/packages/{$this->package->id}/withdraw", ['note' => 'Wrong price found in testing.'])->assertOk();
        $r = $this->actingAs($this->second)->getJson('/api/v1/admin/finance/packages')->assertOk();
        $row = collect($r->json('data'))->firstWhere('code', 'test-50');
        $this->assertFalse($row['on_sale']);
        $this->assertSame(50, $row['credits']);
        $this->assertSame('K50.00', $row['prices']['ZMW']['display']);
        $this->assertSame('K1.00', $row['prices']['ZMW']['per_credit_display']);
        $this->assertSame('US$0.06', $row['prices']['USD']['per_credit_display']);
        $this->assertCount(2, $row['history']);
        $this->assertSame('K1.00 to K100,000.00', $r->json('limits.ZMW.display'));
        $this->assertSame('US$0.50 to US$5,000.00', $r->json('limits.USD.display'));
        $this->assertTrue($r->json('you_can_request'));

        foreach (['youth', 'iaz_staff', 'iaz_admin', 'employer'] as $slug) {
            $this->actingAs($this->user($slug))->getJson('/api/v1/admin/finance/packages')->assertForbidden();
            $this->propose($this->newPackage(), $this->user($slug))->assertForbidden();
        }
    }

    public function test_a_new_package_needs_a_second_person_and_starts_off_sale(): void
    {
        $id = $this->propose($this->newPackage())->assertCreated()->assertJsonPath('data.status', 'requested')->json('data.id');
        $this->assertNull(CreditPackage::where('code', 'starter-30')->first(), 'nothing exists before approval');
        $this->decide($id, 'approve', $this->officer)->assertUnprocessable()->assertJsonPath('message', 'A request must be approved by someone other than the person who made it.');

        $this->decide($id)->assertOk()->assertJsonPath('data.status', 'approved');
        $package = CreditPackage::where('code', 'starter-30')->sole();
        $this->assertFalse($package->active, 'P5: off sale unless asked');
        $this->assertSame(30, $package->credits);
        $this->assertSame([3500, 200], [$package->currentPrice('ZMW')->amount, $package->currentPrice('USD')->amount]);
        $this->assertSame($this->second->id, $package->currentPrice('ZMW')->set_by, 'set by the approver');
        $this->assertArrayNotHasKey('starter-30', $this->buyerSees());

        // Asked to go on sale when approved: the buyer sees it straight away.
        $id = $this->propose($this->newPackage(['code' => 'starter-40', 'credits' => 40, 'put_on_sale' => true]))->json('data.id');
        $this->decide($id)->assertOk();
        $this->assertSame('K35.00', $this->buyerSees()['starter-40']['price']['display']);
        $this->assertSame('US$2.00', $this->buyerSees('KE')['starter-40']['price']['display']);
    }

    public function test_a_new_package_is_validated(): void
    {
        $this->propose($this->newPackage(['code' => 'Bad Code']))->assertJsonValidationErrors('code');
        $this->propose($this->newPackage(['usd_amount' => null]))->assertJsonValidationErrors('usd_amount');
        $this->propose($this->newPackage(['credits' => 0]))->assertJsonValidationErrors('credits');
        $this->propose($this->newPackage(['note' => 'short']))->assertJsonValidationErrors('note');
        $this->propose($this->newPackage(['code' => 'test-50']))->assertUnprocessable()->assertJsonPath('message', 'A package or an open request already uses this code.');
        $this->propose($this->newPackage())->assertCreated();
        $this->propose($this->newPackage(), $this->second)->assertUnprocessable()->assertJsonPath('message', 'A package or an open request already uses this code.');
    }

    public function test_price_limits_are_checked(): void
    {
        $this->change(['zmw_amount' => 99])->assertUnprocessable()->assertJsonPath('message', 'A kwacha price must be between K1.00 and K100,000.00.');
        $this->change(['zmw_amount' => 10000001])->assertUnprocessable();
        $this->change(['usd_amount' => 49])->assertUnprocessable()->assertJsonPath('message', 'A dollar price must be between US$0.50 and US$5,000.00.');
        $this->change(['usd_amount' => 500001])->assertUnprocessable();
        $this->change(['zmw_amount' => 100])->assertCreated();
        $this->change(['usd_amount' => 500000])->assertCreated();
        $this->assertSame(2, CreditPriceRequest::count());
    }

    public function test_an_approved_price_change_reaches_buyers_at_once_and_started_payments_keep_their_price(): void
    {
        $started = Payment::findOrFail($this->actingAs($this->buyer)->postJson('/api/v1/me/credits/purchases', [
            'package' => 'test-50', 'country' => 'ZM', 'accept_terms' => true, 'idempotency_key' => Str::random(24), 'scenario' => 'succeed',
        ])->assertCreated()->json('data.id'));

        $id = $this->change(['zmw_amount' => 6000, 'name' => 'Test pack: fifty credits'])->assertCreated()
            ->assertJsonPath('data.was.zmw.display', 'K50.00')->assertJsonPath('data.zmw.display', 'K60.00')->assertJsonPath('data.usd', null)->json('data.id');
        $this->assertSame('K50.00', $this->buyerSees()['test-50']['price']['display'], 'nothing changes before approval');
        $this->decide($id)->assertOk();

        $this->assertSame('K60.00', $this->buyerSees()['test-50']['price']['display']);
        $this->assertSame('Test pack: fifty credits', $this->buyerSees()['test-50']['name']);
        $this->assertSame('US$3.00', $this->buyerSees('KE')['test-50']['price']['display'], 'the dollar price is untouched');
        $this->assertSame(2, $this->package->prices()->where('currency', 'ZMW')->count());

        app(PaymentLedger::class)->verify($started);
        $this->assertSame(PaymentStatus::Succeeded, $started->refresh()->status);
        $this->assertSame(5000, $started->amount);
        $this->assertSame(50, app(CreditLedger::class)->balance($this->buyer));
    }

    public function test_the_number_of_credits_never_changes(): void
    {
        $this->change(['credits' => 500, 'name' => 'Test pack: renamed'])->assertCreated()->assertJsonPath('data.credits', 50);
        $this->decide(CreditPriceRequest::sole()->id)->assertOk();
        $this->assertSame(50, $this->package->refresh()->credits);
        $this->change(['credits' => 500])->assertUnprocessable()->assertJsonPath('message', 'Nothing would change: give a new name, a new price or put the package back on sale.');
    }

    public function test_a_request_made_before_someone_elses_change_is_refused_as_stale(): void
    {
        $first = $this->change(['zmw_amount' => 6000])->json('data.id');
        $second = $this->change(['usd_amount' => 400], $this->second)->json('data.id');
        $this->decide($first)->assertOk();
        $this->decide($second, 'approve', $this->officer)->assertUnprocessable()->assertJsonPath('message', 'The prices have changed since this request was made; make a new request.');
        $this->assertSame('requested', CreditPriceRequest::findOrFail($second)->status);
        $this->assertSame(300, $this->package->currentPrice('USD')->amount);
        // It can still be rejected or cancelled.
        $this->actingAs($this->second)->postJson("/api/v1/admin/finance/price-requests/{$second}/cancel")->assertOk()->assertJsonPath('data.status', 'cancelled');
    }

    public function test_withdrawing_is_one_person_and_putting_back_on_sale_needs_two(): void
    {
        $url = "/api/v1/admin/finance/packages/{$this->package->id}/withdraw";
        $this->actingAs($this->officer)->postJson($url, ['note' => 'short'])->assertJsonValidationErrors('note');
        $this->actingAs($this->officer)->postJson($url, ['note' => 'Wrong price found in testing.'])->assertOk()->assertJsonPath('data.on_sale', false);
        $this->assertArrayNotHasKey('test-50', $this->buyerSees());
        $this->actingAs($this->officer)->postJson($url, ['note' => 'Wrong price found in testing.'])->assertUnprocessable()->assertJsonPath('message', 'This package is already off sale.');
        $this->actingAs($this->buyer)->postJson('/api/v1/me/credits/purchases', [
            'package' => 'test-50', 'country' => 'ZM', 'accept_terms' => true, 'idempotency_key' => Str::random(24),
        ])->assertStatus(422);

        $id = $this->change(['put_on_sale' => true])->assertCreated()->json('data.id');
        $this->assertArrayNotHasKey('test-50', $this->buyerSees());
        $this->decide($id)->assertOk();
        $this->assertArrayHasKey('test-50', $this->buyerSees());
        $this->change(['put_on_sale' => true])->assertUnprocessable()->assertJsonPath('message', 'This package is already on sale.');
    }

    public function test_requests_are_cancelled_only_by_their_requester_and_decided_once(): void
    {
        $id = $this->change(['zmw_amount' => 6000])->json('data.id');
        $this->actingAs($this->second)->postJson("/api/v1/admin/finance/price-requests/{$id}/cancel")->assertUnprocessable();
        $this->decide($id, 'reject')->assertOk()->assertJsonPath('data.status', 'rejected');
        $this->decide($id)->assertUnprocessable()->assertJsonPath('message', 'This request has already been decided.');
        $this->actingAs($this->officer)->postJson("/api/v1/admin/finance/price-requests/{$id}/cancel")->assertUnprocessable();
        $this->assertSame(5000, $this->package->currentPrice('ZMW')->amount);

        // Deciding needs finance.approve: a role without it is refused by the route.
        $this->decide($id, 'approve', $this->user('iaz_admin'))->assertForbidden();
    }

    public function test_open_price_requests_are_listed_for_approval(): void
    {
        $id = $this->change(['zmw_amount' => 6000])->json('data.id');
        $mine = collect($this->actingAs($this->officer)->getJson('/api/v1/admin/finance/requests')->assertOk()->json('data.price_requests'))->firstWhere('id', $id);
        $this->assertTrue($mine['you_requested']);
        $this->assertFalse($mine['you_can_decide']);
        $theirs = collect($this->actingAs($this->second)->getJson('/api/v1/admin/finance/requests')->json('data.price_requests'))->firstWhere('id', $id);
        $this->assertFalse($theirs['you_requested']);
        $this->assertTrue($theirs['you_can_decide']);
        $this->assertSame('test-50', $theirs['code']);
        $this->assertSame(1, collect($this->actingAs($this->second)->getJson('/api/v1/admin/finance/packages')->json('data'))->firstWhere('code', 'test-50')['open_requests']);
    }

    public function test_every_step_is_audited_with_old_and_new_amounts(): void
    {
        $id = $this->change(['zmw_amount' => 6000])->json('data.id');
        $this->decide($id)->assertOk();
        $cancelled = $this->change(['usd_amount' => 400])->json('data.id');
        $this->actingAs($this->officer)->postJson("/api/v1/admin/finance/price-requests/{$cancelled}/cancel")->assertOk();
        $rejected = $this->change(['usd_amount' => 450])->json('data.id');
        $this->decide($rejected, 'reject')->assertOk();
        $this->actingAs($this->officer)->postJson("/api/v1/admin/finance/packages/{$this->package->id}/withdraw", ['note' => 'Wrong price found in testing.'])->assertOk();

        $requested = AuditLog::where('action', 'finance.price_change_requested')->where('subject_id', $id)->sole();
        $this->assertEquals(['name' => 'Test pack: 50 credits', 'ZMW' => 5000, 'USD' => 300, 'on_sale' => true], $requested->metadata['old']);   // jsonb orders keys itself
        $this->assertSame(6000, $requested->metadata['new']['ZMW']);
        $approved = AuditLog::where('action', 'finance.price_change_approved')->sole();
        $this->assertSame($this->second->id, $approved->actor_id);
        $this->assertSame(5000, $approved->metadata['old']['ZMW']);
        $this->assertSame(1, AuditLog::where('action', 'finance.price_change_cancelled')->count());
        $this->assertSame(1, AuditLog::where('action', 'finance.price_change_rejected')->count());
        $withdrawn = AuditLog::where('action', 'finance.package_withdrawn')->sole();
        $this->assertSame('Wrong price found in testing.', $withdrawn->metadata['note']);
    }
}
