<?php

namespace Tests\Feature\Entitlements;

use App\Modules\Audit\Models\AuditLog;
use App\Modules\Entitlements\Models\EntitlementGrant;
use App\Modules\Entitlements\Models\PartnerAgreement;
use App\Modules\Entitlements\Services\Entitlements;

/** M5a.3 (D-139, E3, E4, E5, E8): grants and partner agreements under two-person control. */
class GrantsAndAgreementsTest extends EntitlementsTestCase
{
    public function test_only_finance_staff_manage_and_others_see_or_nothing(): void
    {
        $admin = $this->user('iaz_admin');
        $this->actingAsFresh($admin)->getJson('/api/v1/admin/entitlements')->assertOk()->assertJsonPath('data.you.can_manage', false);
        $this->requestGrant(as: $admin)->assertForbidden();
        $this->actingAsFresh($this->user('iaz_staff'))->getJson('/api/v1/admin/entitlements')->assertForbidden();
        $this->actingAsFresh($this->owner)->getJson('/api/v1/admin/entitlements/grants')->assertForbidden();
        $this->actingAsFresh($this->officer)->getJson('/api/v1/admin/entitlements')->assertOk()
            ->assertJsonPath('data.catalogue.0.code', self::FEATURE)->assertJsonPath('data.catalogue.0.free_value', 20)
            ->assertJsonPath('data.catalogue.0.period', 'rolling_24h');
    }

    public function test_a_grant_is_approved_by_a_second_person_and_the_organisation_is_told(): void
    {
        $id = $this->requestGrant()->assertCreated()->assertJsonPath('data.status', 'requested')->json('data.id');
        $this->assertSame([], $this->notices($this->owner));
        $this->decideGrant($id, 'approve', $this->officer)->assertStatus(422)
            ->assertJsonPath('message', 'A grant must be approved by someone other than the person who requested it.');
        $this->decideGrant($id)->assertOk()->assertJsonPath('data.state', 'current')->assertJsonPath('data.decided_by', $this->second->full_name);
        $this->decideGrant($id)->assertStatus(422)->assertJsonPath('message', 'This grant has already been decided.');

        $this->assertSame(50, app(Entitlements::class)->limit($this->org, self::FEATURE));
        $notice = $this->notices($this->owner, 'allowance_granted')[0];
        $this->assertSame("/app/employer/organisations/{$this->org->id}/allowances", $notice['link']);
        $this->assertStringContainsString('can now use up to 50 invitations in any 24 hours until', $notice['body']);
        $this->assertSame([], $this->notices($this->recruiter), 'recruiters are not told about allowances they did not ask for');
        $this->assertSame(['entitlements.grant_requested', 'entitlements.grant_approved'],
            AuditLog::where('action', 'like', 'entitlements.%')->orderBy('id')->pluck('action')->all());
    }

    public function test_a_grant_lasts_at_most_twelve_months_and_must_end_in_the_future(): void
    {
        $start = now('Africa/Lusaka');
        $this->requestGrant(['starts_on' => $start->toDateString(), 'ends_on' => $start->copy()->addYear()->toDateString()])->assertStatus(422)
            ->assertJsonPath('message', 'A grant lasts at most 12 months; renew it with a new grant.');
        $this->requestGrant(['starts_on' => $start->toDateString(), 'ends_on' => $start->copy()->addYear()->subDay()->toDateString()])->assertCreated();
        $this->requestGrant(['starts_on' => $this->date(-20), 'ends_on' => $this->date(-1)])->assertStatus(422);
    }

    public function test_the_requester_may_cancel_an_open_grant_request_and_nobody_else(): void
    {
        $id = $this->requestGrant()->json('data.id');
        $this->actingAsFresh($this->second)->postJson("/api/v1/admin/entitlements/grants/{$id}/cancel")->assertStatus(422);
        $this->actingAsFresh($this->officer)->postJson("/api/v1/admin/entitlements/grants/{$id}/cancel")->assertOk()->assertJsonPath('data.status', 'cancelled');
        $this->decideGrant($id)->assertStatus(422);
    }

    public function test_revoking_tells_the_organisation_at_once(): void
    {
        $grant = $this->grant(50);
        $this->actingAsFresh($this->officer)->postJson("/api/v1/admin/entitlements/grants/{$grant->id}/revoke", ['reason' => 'short'])->assertJsonValidationErrors('reason');
        $this->actingAsFresh($this->officer)->postJson("/api/v1/admin/entitlements/grants/{$grant->id}/revoke", ['reason' => 'The programme ended early.'])
            ->assertOk()->assertJsonPath('data.state', 'revoked');
        $this->assertSame(20, app(Entitlements::class)->limit($this->org, self::FEATURE));
        $notice = $this->notices($this->owner, 'allowance_ended')[0];
        $this->assertStringContainsString('It is back to 20 in any 24 hours.', $notice['body']);
        $this->actingAsFresh($this->officer)->postJson("/api/v1/admin/entitlements/grants/{$grant->id}/revoke", ['reason' => 'The programme ended early.'])->assertStatus(422);
    }

    public function test_an_agreement_is_approved_by_a_second_person_and_never_changes(): void
    {
        $this->requestAgreement(['terms' => [['feature' => self::FEATURE, 'value' => 20]]])->assertStatus(422);
        $this->requestAgreement(['terms' => []])->assertJsonValidationErrors('terms');
        $id = $this->requestAgreement()->assertCreated()->assertJsonPath('data.status', 'requested')->assertJsonPath('data.terms.0.value', 60)->json('data.id');
        $this->requestAgreement()->assertStatus(422)->assertJsonPath('message', 'An agreement already uses this reference.');
        $this->add($id, [$this->org->id])->assertStatus(422);
        $this->actingAsFresh($this->officer)->postJson("/api/v1/admin/entitlements/agreements/{$id}/approve", ['note' => 'Signed copy checked.'])->assertStatus(422);
        $this->actingAsFresh($this->officer)->postJson("/api/v1/admin/entitlements/agreements/{$id}/approve", ['note' => 'Signed copy checked.'])->assertStatus(422);
        $this->actingAsFresh($this->second)->postJson("/api/v1/admin/entitlements/agreements/{$id}/approve", ['note' => 'Signed copy checked.'])
            ->assertOk()->assertJsonPath('data.status', 'approved')->assertJsonPath('data.running', true);

        $shown = $this->actingAsFresh($this->user('iaz_admin'))->getJson("/api/v1/admin/entitlements/agreements/{$id}")->assertOk();
        $this->assertSame('programme@example.org', $shown->json('data.contact_email'));
    }

    public function test_one_finance_officer_adds_organisations_within_the_agreement(): void
    {
        $id = $this->agreement();
        $other = $this->organisation('Kafue Traders');
        $third = $this->organisation('Lusaka Water');
        $this->add($id, [$this->org->id, $other->id])->assertCreated()->assertJsonPath('data.added', 2);
        $this->add($id, [$this->org->id])->assertStatus(422)->assertJsonPath('message', 'An organisation chosen is already covered by this agreement.');
        $this->add($id, [$third->id])->assertStatus(422)->assertJsonPath('message', 'This agreement covers at most 2 organisations; 2 are covered now.');

        $this->assertSame(60, app(Entitlements::class)->limit($this->org, self::FEATURE));
        $grant = EntitlementGrant::where('organisation_id', $this->org->id)->sole();
        $agreement = PartnerAgreement::findOrFail($id);
        $this->assertSame('sponsored', $grant->source);
        $this->assertTrue($grant->ends_at->equalTo($agreement->ends_at));
        $body = $this->notices($this->owner, 'allowance_granted')[0]['body'];
        $this->assertStringContainsString('can now use up to 60 invitations in any 24 hours', $body);

        // Removing one makes room for another; the removed organisation is told at once.
        $this->actingAsFresh($this->officer)->postJson("/api/v1/admin/entitlements/agreements/{$id}/organisations/{$other->id}/remove", ['reason' => 'Left the programme in March.'])
            ->assertOk()->assertJsonPath('data.revoked', 1);
        $this->add($id, [$third->id])->assertCreated();
        $this->assertSame(20, app(Entitlements::class)->limit($other, self::FEATURE));
        $this->assertCount(3, $this->actingAsFresh($this->officer)->getJson("/api/v1/admin/entitlements/agreements/{$id}")->json('data.organisations'));
    }

    public function test_sponsored_grants_never_outlast_twelve_months_or_the_agreement(): void
    {
        $id = $this->agreement(['starts_on' => $this->date(0), 'ends_on' => $this->date(700)]);
        $this->add($id, [$this->org->id])->assertCreated();
        $grant = EntitlementGrant::where('organisation_id', $this->org->id)->sole();
        $this->assertTrue($grant->ends_at->equalTo($grant->starts_at->copy()->addMonths(12)));
    }

    public function test_cancelling_is_asked_by_one_and_confirmed_by_another_and_revokes_every_grant(): void
    {
        $id = $this->agreement();
        $this->add($id, [$this->org->id])->assertCreated();
        $this->actingAsFresh($this->officer)->postJson("/api/v1/admin/entitlements/agreements/{$id}/cancel", ['reason' => 'The partner withdrew funding.'])
            ->assertOk()->assertJsonPath('data.cancellation.reason', 'The partner withdrew funding.');
        $this->add($id, [$this->organisation('Kafue Traders')->id])->assertStatus(422);
        $this->actingAsFresh($this->officer)->postJson("/api/v1/admin/entitlements/agreements/{$id}/cancellation/confirm")->assertStatus(422)
            ->assertJsonPath('message', 'A cancellation must be confirmed by someone other than the person who asked for it.');

        // Turned down: nothing changes and it can be asked again.
        $this->actingAsFresh($this->second)->postJson("/api/v1/admin/entitlements/agreements/{$id}/cancellation/turn-down")->assertOk()->assertJsonPath('data.cancellation', null);
        $this->assertSame(60, app(Entitlements::class)->limit($this->org, self::FEATURE));
        $this->actingAsFresh($this->officer)->postJson("/api/v1/admin/entitlements/agreements/{$id}/cancel", ['reason' => 'The partner withdrew funding.'])->assertOk();
        $this->actingAsFresh($this->second)->postJson("/api/v1/admin/entitlements/agreements/{$id}/cancellation/confirm")->assertOk()->assertJsonPath('data.status', 'cancelled');

        $this->assertSame(20, app(Entitlements::class)->limit($this->org, self::FEATURE));
        $this->assertStringContainsString('The partner agreement IAZ-2027-01 was cancelled: The partner withdrew funding.',
            implode(' ', array_column($this->notices($this->owner, 'allowance_ended'), 'body')).' '.EntitlementGrant::sole()->revoke_reason);
        $this->assertSame(1, AuditLog::where('action', 'entitlements.agreement_cancelled')->count());
    }

    public function test_the_grants_list_searches_by_organisation_and_shows_the_waiting_counts(): void
    {
        $this->grant(30);
        $this->requestGrant(['organisation_id' => $this->organisation('Kafue Traders')->id])->assertCreated();
        $list = $this->actingAsFresh($this->officer)->getJson('/api/v1/admin/entitlements/grants?q=copperbelt')->assertOk();
        $this->assertSame(['Copperbelt Solar Ltd'], array_column(array_column($list->json('data'), 'holder'), 'name'));
        $this->assertSame(1, $this->actingAsFresh($this->officer)->getJson('/api/v1/admin/entitlements/grants?status=requested')->json('meta.total'));
        $this->actingAsFresh($this->officer)->getJson('/api/v1/admin/entitlements')->assertJsonPath('data.waiting.grants', 1);
    }
}
