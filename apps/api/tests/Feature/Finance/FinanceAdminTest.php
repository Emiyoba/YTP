<?php

namespace Tests\Feature\Finance;

use App\Models\User;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Credits\Services\CreditLedger;
use App\Modules\Finance\Models\CreditRequest;
use App\Modules\Identity\Models\Role;
use App\Modules\Payments\Models\Payment;
use App\Modules\Payments\Models\PaymentRefund;
use App\Modules\Payments\Services\PaymentLedger;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Str;
use Tests\Feature\Identity\IdentityTestCase;

/** M4.5 finance administration (D-121; F5, F7, F14). */
class FinanceAdminTest extends IdentityTestCase
{
    private const FINANCE = ['credits.adjust', 'credits.award', 'credits.prices.manage', 'credits.view_all', 'finance.approve', 'finance.reconcile', 'payments.refund', 'payments.view_all'];

    private User $person;

    private User $officer;

    private User $second;

    protected function setUp(): void
    {
        parent::setUp();
        Artisan::call('ytp:credit-packages-test');
        $this->person = $this->user('youth');
        $this->officer = $this->user('finance_officer');
        $this->second = $this->user('finance_officer');
    }

    private function paid(): Payment
    {
        $id = $this->actingAs($this->person)->postJson('/api/v1/me/credits/purchases', [
            'package' => 'test-50', 'country' => 'ZM', 'accept_terms' => true, 'idempotency_key' => Str::random(24), 'scenario' => 'succeed',
        ])->assertCreated()->json('data.id');

        return app(PaymentLedger::class)->verify(Payment::findOrFail($id));
    }

    private function balance(): int
    {
        return app(CreditLedger::class)->balance($this->person);
    }

    public function test_only_the_finance_officer_and_super_administrator_hold_finance_permissions(): void
    {
        $role = Role::where('slug', 'finance_officer')->sole();
        $this->assertSame('YTP Finance Officer', $role->name);
        $this->assertTrue($role->isStaff());
        $this->assertFalse($role->self_registrable || $role->requestable);
        // M5a (D-139) adds allowances: seeing them and managing grants and agreements.
        $expected = array_merge(self::FINANCE, ['entitlements.grants.manage', 'entitlements.view', 'workspace.admin.access']);
        sort($expected);
        $this->assertSame($expected, $role->permissions->pluck('slug')->sort()->values()->all());

        foreach (Role::with('permissions')->get() as $r) {
            $slugs = $r->permissions->pluck('slug')->all();
            $held = array_values(array_intersect(self::FINANCE, $r->permissions->pluck('slug')->sort()->values()->all()));
            $expected = in_array($r->slug, ['finance_officer', 'super_admin'], true) ? self::FINANCE : [];
            $this->assertSame($expected, $held, "{$r->slug} holds the wrong finance permissions");
            $this->assertSame(in_array($r->slug, ['finance_officer', 'super_admin'], true), in_array('entitlements.grants.manage', $slugs, true), "{$r->slug}: entitlements.grants.manage");
            $this->assertSame(in_array($r->slug, ['finance_officer', 'iaz_admin', 'super_admin'], true), in_array('entitlements.view', $slugs, true), "{$r->slug}: entitlements.view");
        }
    }

    public function test_only_a_super_administrator_assigns_the_finance_role(): void
    {
        $target = $this->user('youth');
        $this->actingAs($this->user('iaz_admin'))->putJson("/api/v1/admin/users/{$target->id}/roles", ['roles' => ['youth', 'finance_officer']])->assertUnprocessable()->assertJsonValidationErrors('roles');
        $this->actingAs($this->user('finance_officer'))->putJson("/api/v1/admin/users/{$target->id}/roles", ['roles' => ['youth', 'finance_officer']])->assertForbidden();
        $this->actingAs($this->user('super_admin'))->putJson("/api/v1/admin/users/{$target->id}/roles", ['roles' => ['youth', 'finance_officer']])->assertOk();
        $this->assertTrue($target->refresh()->hasPermission('finance.approve'));
    }

    public function test_people_without_finance_permissions_are_refused_everywhere(): void
    {
        $payment = $this->paid();
        foreach (['youth', 'iaz_staff', 'iaz_admin', 'registry_officer'] as $slug) {
            $this->actingAs($this->user($slug));
            $this->getJson('/api/v1/admin/finance/payments')->assertForbidden();
            $this->getJson("/api/v1/admin/finance/payments/{$payment->id}")->assertForbidden();
            $this->getJson("/api/v1/admin/finance/people/{$this->person->id}/credits")->assertForbidden();
            $this->postJson("/api/v1/admin/finance/payments/{$payment->id}/refunds", ['reason' => 'double_charge', 'note' => 'Charged twice for one order.'])->assertForbidden();
            $this->postJson('/api/v1/admin/finance/credit-requests', ['kind' => 'award', 'user_id' => $this->person->id, 'credits' => 10, 'note' => 'Programme award for testing.'])->assertForbidden();
            $this->getJson('/api/v1/admin/finance/reconciliation')->assertForbidden();
        }
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/admin/finance/payments')->assertUnauthorized();
    }

    public function test_staff_search_payments_and_see_history_and_credits_without_provider_payloads(): void
    {
        $payment = $this->paid();
        $this->actingAs($this->officer);
        $this->getJson('/api/v1/admin/finance/payments?q='.strtolower($payment->reference))->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.person.id', $this->person->id);
        $this->getJson('/api/v1/admin/finance/payments?q='.$this->person->email)->assertOk()->assertJsonPath('meta.total', 1);
        $this->getJson('/api/v1/admin/finance/payments?status=failed')->assertOk()->assertJsonPath('meta.total', 0);

        $detail = $this->getJson("/api/v1/admin/finance/payments/{$payment->id}")->assertOk();
        $this->assertContains('fulfilled', collect($detail->json('data.events'))->pluck('type')->all());
        $this->assertStringNotContainsString('payload', $detail->getContent());
        $this->assertStringNotContainsString('idempotency', $detail->getContent());

        $this->getJson("/api/v1/admin/finance/people/{$this->person->id}/credits")->assertOk()
            ->assertJsonPath('data.balance', 50)->assertJsonPath('data.history.0.type', 'purchase');
    }

    public function test_an_award_needs_a_second_person_and_is_audited(): void
    {
        $id = $this->actingAs($this->officer)->postJson('/api/v1/admin/finance/credit-requests', [
            'kind' => 'award', 'user_id' => $this->person->id, 'credits' => 25, 'note' => 'Graduate programme welcome award.', 'related_reference' => 'PROG-2026',
        ])->assertCreated()->assertJsonPath('data.status', 'requested')->json('data.id');
        $this->assertSame(0, $this->balance());

        $this->postJson("/api/v1/admin/finance/credit-requests/{$id}/approve", ['note' => 'Approving my own request.'])->assertStatus(422);
        $this->getJson('/api/v1/admin/finance/requests')->assertOk()->assertJsonPath('data.credit_requests.0.you_can_decide', false)->assertJsonPath('data.credit_requests.0.you_requested', true);
        $this->actingAs($this->second)->getJson('/api/v1/admin/finance/requests')->assertJsonPath('data.credit_requests.0.you_can_decide', true)->assertJsonPath('data.credit_requests.0.you_requested', false);
        $this->postJson("/api/v1/admin/finance/credit-requests/{$id}/approve", ['note' => 'Matches the programme list.'])->assertOk()->assertJsonPath('data.status', 'approved');
        $this->assertSame(25, $this->balance());
        $this->postJson("/api/v1/admin/finance/credit-requests/{$id}/approve", ['note' => 'Approving it a second time.'])->assertStatus(422);
        $this->assertSame(25, $this->balance());

        $this->assertSame(1, AuditLog::where('action', 'finance.credit_award_requested')->where('actor_id', $this->officer->id)->count());
        $this->assertSame(1, AuditLog::where('action', 'finance.credit_award_approved')->where('actor_id', $this->second->id)->count());
    }

    public function test_adjustments_never_take_a_balance_below_zero_and_can_be_rejected_or_cancelled(): void
    {
        $this->paid();
        $make = fn (int $credits) => $this->actingAs($this->officer)->postJson('/api/v1/admin/finance/credit-requests', ['kind' => 'adjustment', 'user_id' => $this->person->id, 'credits' => $credits, 'note' => 'Correcting a test balance.'])->assertCreated()->json('data.id');

        $tooMuch = $make(-60);
        $this->actingAs($this->second)->postJson("/api/v1/admin/finance/credit-requests/{$tooMuch}/approve", ['note' => 'Approving the correction.'])->assertStatus(422)->assertJsonPath('message', 'The person does not have enough credits for this adjustment.');
        $this->assertSame(CreditRequest::REQUESTED, CreditRequest::find($tooMuch)->status);

        $this->postJson("/api/v1/admin/finance/credit-requests/{$tooMuch}/reject", ['note' => 'Too large a correction.'])->assertOk()->assertJsonPath('data.status', 'rejected');
        $ok = $make(-20);
        $this->actingAs($this->second)->postJson("/api/v1/admin/finance/credit-requests/{$ok}/approve", ['note' => 'Approving the correction.'])->assertOk();
        $this->assertSame(30, $this->balance());

        $cancel = $make(5);
        $this->actingAs($this->second)->postJson("/api/v1/admin/finance/credit-requests/{$cancel}/cancel")->assertStatus(422);
        $this->actingAs($this->officer)->postJson("/api/v1/admin/finance/credit-requests/{$cancel}/cancel")->assertOk()->assertJsonPath('data.status', 'cancelled');
        $this->postJson('/api/v1/admin/finance/credit-requests', ['kind' => 'award', 'user_id' => $this->person->id, 'credits' => -5, 'note' => 'A negative award is wrong.'])->assertStatus(422);
        $this->postJson('/api/v1/admin/finance/credit-requests', ['kind' => 'award', 'user_id' => $this->person->id, 'credits' => 5, 'note' => 'short'])->assertStatus(422)->assertJsonValidationErrors('note');
    }

    public function test_a_refund_through_the_staff_api_needs_two_people_and_is_audited(): void
    {
        $payment = $this->paid();
        $id = $this->actingAs($this->officer)->postJson("/api/v1/admin/finance/payments/{$payment->id}/refunds", ['reason' => 'double_charge', 'note' => 'Charged twice for one order.'])
            ->assertCreated()->assertJsonPath('data.status', 'requested')->json('data.id');
        $this->postJson("/api/v1/admin/finance/payments/{$payment->id}/refunds", ['reason' => 'changed_mind', 'note' => 'Does not want the credits.'])->assertStatus(422)->assertJsonValidationErrors('reason');
        $this->postJson("/api/v1/admin/finance/refunds/{$id}/approve", ['note' => 'Approving my own refund.'])->assertStatus(422);

        $this->actingAs($this->second)->postJson("/api/v1/admin/finance/refunds/{$id}/approve", ['note' => 'Two charges on the provider statement.'])
            ->assertOk()->assertJsonPath('data.status', 'succeeded')->assertJsonPath('data.credits_reversed', 50);
        $this->assertSame(0, $this->balance());
        $this->assertSame(1, AuditLog::where('action', 'finance.refund_requested')->count());
        $this->assertSame(1, AuditLog::where('action', 'finance.refund_approved')->where('actor_id', $this->second->id)->count());
        $this->assertSame(PaymentRefund::SUCCEEDED, PaymentRefund::find($id)->status);
    }

    public function test_a_provider_reversal_is_recorded_by_one_person_with_a_note(): void
    {
        $payment = $this->paid();
        $this->actingAs($this->officer)->postJson("/api/v1/admin/finance/payments/{$payment->id}/reversals", ['note' => 'Chargeback notice from the bank.'])
            ->assertCreated()->assertJsonPath('data.kind', 'provider_reversal')->assertJsonPath('data.credits_reversed', 50);
        $this->assertSame(1, AuditLog::where('action', 'finance.provider_reversal_recorded')->count());
        $this->postJson("/api/v1/admin/finance/payments/{$payment->id}/reversals", ['note' => 'Chargeback notice from the bank.'])->assertStatus(422);
    }

    public function test_the_super_administrator_has_full_finance_access_but_still_needs_a_second_person(): void
    {
        $super = $this->user('super_admin');
        $id = $this->actingAs($super)->postJson('/api/v1/admin/finance/credit-requests', ['kind' => 'award', 'user_id' => $this->person->id, 'credits' => 10, 'note' => 'Campaign award for testing.'])->assertCreated()->json('data.id');
        $this->postJson("/api/v1/admin/finance/credit-requests/{$id}/approve", ['note' => 'Approving my own request.'])->assertStatus(422);
        $this->actingAs($this->officer)->postJson("/api/v1/admin/finance/credit-requests/{$id}/approve", ['note' => 'Campaign list checked.'])->assertOk();
        $this->assertSame(10, $this->balance());
    }
}
