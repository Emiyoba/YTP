<?php

namespace Tests\Feature\Entitlements;

use App\Modules\Entitlements\Models\EntitlementRequest;
use App\Modules\Entitlements\Services\Entitlements;
use App\Modules\Opportunities\Models\OrganisationMember;
use Illuminate\Support\Facades\Artisan;

/** M5a.4 and M5a.5 (D-139, E7, E9): asking for more, the organisation's view and the ending notices. */
class AllowanceRequestTest extends EntitlementsTestCase
{
    public function test_any_member_may_ask_and_the_owners_are_told(): void
    {
        $this->ask()->assertCreated()->assertJsonPath('data.status', 'open')->assertJsonPath('data.value_asked', 40)
            ->assertJsonPath('data.asked_by', $this->recruiter->full_name);
        $notice = $this->notices($this->owner, 'allowance_requested')[0];
        $this->assertStringContainsString("{$this->recruiter->full_name} asked YTP for a higher limit of Invitations to apply", $notice['body']);
        $this->assertSame([], $this->notices($this->recruiter), 'the person who asked is not told about their own request');

        $this->ask($this->user('employer'))->assertNotFound();
        $this->actingAsFresh($this->user('youth'))->postJson("/api/v1/employer/organisations/{$this->org->id}/allowances/requests", [])->assertForbidden();
        $this->actingAsFresh($this->officer)->getJson('/api/v1/admin/entitlements')->assertJsonPath('data.waiting.requests', 1);
    }

    public function test_one_open_request_and_at_most_three_in_thirty_days(): void
    {
        $first = $this->ask()->assertCreated()->json('data.id');
        $this->ask($this->owner)->assertStatus(422)->assertJsonPath('message', 'Your organisation already has a request waiting for YTP. You will be told when it is decided.');
        $this->actingAsFresh($this->owner)->postJson("/api/v1/employer/organisations/{$this->org->id}/allowances/requests/{$first}/withdraw")->assertStatus(422);
        $this->actingAsFresh($this->recruiter)->postJson("/api/v1/employer/organisations/{$this->org->id}/allowances/requests/{$first}/withdraw")
            ->assertOk()->assertJsonPath('data.status', 'withdrawn');
        $second = $this->ask()->assertCreated()->json('data.id');
        $this->actingAsFresh($this->officer)->postJson("/api/v1/admin/entitlements/requests/{$second}/decline", ['message' => 'Your current use fits the free limit.'])->assertOk();
        $this->ask()->assertCreated();
        $this->actingAsFresh($this->officer)->postJson('/api/v1/admin/entitlements/requests/'.EntitlementRequest::latest()->value('id').'/decline', ['message' => 'Your current use fits the free limit.'])->assertOk();
        $this->ask()->assertStatus(422)->assertJsonPath('message', 'Your organisation can ask at most 3 times in 30 days for this.');
        $this->travel(31)->days();
        $this->ask()->assertCreated();
    }

    public function test_a_suspended_organisation_cannot_ask_and_values_are_checked(): void
    {
        $this->ask(data: ['value' => 20])->assertStatus(422);
        $this->ask(data: ['reason' => 'Need more'])->assertJsonValidationErrors('reason');
        $this->org->forceFill(['suspended_at' => now()])->save();
        $this->ask()->assertStatus(422)->assertJsonPath('message', 'A suspended organisation cannot ask for more.');
    }

    public function test_a_grant_answering_a_request_grants_it_when_approved_and_both_are_told(): void
    {
        $request = $this->ask()->json('data.id');
        $grant = $this->requestGrant(['request_id' => $request, 'value' => 40])->assertCreated()->json('data.id');
        $this->actingAsFresh($this->officer)->getJson('/api/v1/admin/entitlements/requests')->assertJsonPath('data.0.grant_proposed', $grant)
            ->assertJsonPath('data.0.current.value', 20);

        // Rejected: the request stays open for another answer.
        $this->decideGrant($grant, 'reject')->assertOk();
        $this->assertSame('open', EntitlementRequest::findOrFail($request)->status);
        $grant = $this->requestGrant(['request_id' => $request, 'value' => 40])->json('data.id');
        $this->decideGrant($grant)->assertOk();

        $this->assertSame('granted', EntitlementRequest::findOrFail($request)->status);
        foreach ([$this->owner, $this->recruiter] as $person) {
            $this->assertStringContainsString('can now use up to 40 invitations in any 24 hours until', $this->notices($person, 'allowance_granted')[0]['body']);
        }
        $view = $this->actingAsFresh($this->recruiter)->getJson("/api/v1/employer/organisations/{$this->org->id}/allowances")->assertOk();
        $this->assertSame('granted', $view->json('data.requests.0.status'));
        $this->assertSame(40, $view->json('data.requests.0.grant.value'));
        $this->assertTrue($view->json('data.requests.0.yours'));
        $this->assertSame(40, $view->json('data.features.0.value'));
        $this->assertSame(40, $view->json('data.holdings.0.value'));
    }

    public function test_a_request_is_answered_by_a_place_in_a_partner_agreement(): void
    {
        $request = $this->ask()->json('data.id');
        $agreement = $this->agreement();
        $this->add($agreement, [$this->org->id, $this->organisation('Kafue Traders')->id], ['request_id' => $request])->assertStatus(422);
        $this->add($agreement, [$this->org->id], ['request_id' => $request])->assertCreated();
        $this->assertSame('granted', EntitlementRequest::findOrFail($request)->status);
        $this->assertSame(60, app(Entitlements::class)->limit($this->org, self::FEATURE));
        $this->assertCount(1, $this->notices($this->recruiter, 'allowance_granted'));
    }

    public function test_declining_tells_the_organisation_with_the_message(): void
    {
        $request = $this->ask()->json('data.id');
        $this->actingAsFresh($this->officer)->postJson("/api/v1/admin/entitlements/requests/{$request}/decline", ['message' => 'short'])->assertJsonValidationErrors('message');
        $this->actingAsFresh($this->user('iaz_admin'))->postJson("/api/v1/admin/entitlements/requests/{$request}/decline", ['message' => 'Your use fits the free limit.'])->assertForbidden();
        $this->actingAsFresh($this->officer)->postJson("/api/v1/admin/entitlements/requests/{$request}/decline", ['message' => 'Your use fits the free limit.'])->assertOk();
        foreach ([$this->owner, $this->recruiter] as $person) {
            $notice = $this->notices($person, 'allowance_declined')[0];
            $this->assertSame("YTP did not raise {$this->org->name}'s limit", $notice['title']);
        }
        // The list entry carries the first line; the email carries the message too.
        $this->assertSame('Your use fits the free limit.', EntitlementRequest::sole()->message);
        $this->actingAsFresh($this->recruiter)->getJson("/api/v1/employer/organisations/{$this->org->id}/allowances")
            ->assertJsonPath('data.requests.0.message', 'Your use fits the free limit.')->assertJsonPath('data.requests.0.status', 'declined');
    }

    public function test_an_organisation_sees_only_its_own_allowances(): void
    {
        $this->grant(30);
        $other = $this->organisation('Kafue Traders');
        $this->actingAsFresh($this->owner)->getJson("/api/v1/employer/organisations/{$other->id}/allowances")->assertNotFound();
        $view = $this->actingAsFresh($this->owner)->getJson("/api/v1/employer/organisations/{$this->org->id}/allowances")->assertOk();
        $this->assertSame(30, $view->json('data.features.0.value'));
        $this->assertSame(3, $view->json('data.features.0.requests_left'));
        $this->assertSame('complimentary', $view->json('data.holdings.0.source'));
    }

    public function test_a_person_sees_a_section_only_while_holding_a_grant_and_it_is_in_the_data_download(): void
    {
        $person = $this->user('youth', 'employer');
        $this->actingAsFresh($person)->getJson('/api/v1/me/entitlements')->assertOk()->assertExactJson(['data' => []]);
        $this->define('talent.boost', 'person', 'boolean');
        $id = $this->requestGrant(['holder' => 'person', 'user_id' => $person->id, 'organisation_id' => null, 'feature' => 'talent.boost', 'value' => 1])->json('data.id');
        $this->decideGrant($id)->assertOk();
        $this->actingAsFresh($person)->getJson('/api/v1/me/entitlements')->assertOk()->assertJsonPath('data.0.feature', 'talent.boost');
        $this->assertStringContainsString('Your account can now use Talent boost until', $this->notices($person, 'allowance_granted')[0]['body']);
        $this->assertSame('talent', $this->notices($person, 'allowance_granted')[0]['workspace']);

        // A young person who also works for an organisation finds their grants and requests in their download.
        OrganisationMember::create(['organisation_id' => $this->org->id, 'user_id' => $person->id, 'role' => 'recruiter', 'joined_at' => now()]);
        $this->ask($person)->assertCreated();
        $download = $this->actingAsFresh($person)->getJson('/api/v1/me/data-export')->assertOk();
        $this->assertSame('Talent boost', $download->json('entitlement_grants.0.feature'));
        $this->assertSame('Copperbelt Solar Ltd', $download->json('allowance_requests.0.organisation'));
        $this->assertSame('open', $download->json('allowance_requests.0.status'));
        $this->assertStringNotContainsString($this->second->full_name, $download->getContent());
    }

    public function test_notices_fourteen_days_before_and_on_the_day_once_unless_a_new_grant_follows_on(): void
    {
        $ending = $this->grant(50, ['ends_on' => $this->date(20)]);
        $followed = $this->grant(40, ['organisation_id' => ($other = $this->organisation('Kafue Traders', $kafueOwner = $this->user('employer')))->id, 'ends_on' => $this->date(20)]);
        $this->grant(45, ['organisation_id' => $other->id, 'starts_on' => $this->date(21), 'ends_on' => $this->date(90)]);

        Artisan::call('ytp:entitlement-notices');
        $this->assertSame([], $this->notices($this->owner, 'allowance_ending'));

        $this->travel(7)->days();
        Artisan::call('ytp:entitlement-notices');
        Artisan::call('ytp:entitlement-notices');
        $soon = $this->notices($this->owner, 'allowance_ending');
        $this->assertCount(1, $soon);
        $this->assertStringContainsString('ends on '.$ending->ends_at->copy()->subSecond()->setTimezone('Africa/Lusaka')->format('j F Y').'. After that it is 20.', $soon[0]['body']);
        $this->assertSame([], $this->notices($kafueOwner, 'allowance_ending'), 'a grant followed by a new one sends nothing');
        $this->assertNotNull($followed);

        $this->travelTo($ending->ends_at->copy()->subHours(3));
        Artisan::call('ytp:entitlement-notices');
        Artisan::call('ytp:entitlement-notices');
        $titles = collect($this->notices($this->owner, 'allowance_ending'))->pluck('title')->sort()->values()->all();
        $this->assertSame([
            "{$this->org->name}'s higher limit ends on ".$ending->ends_at->copy()->subSecond()->setTimezone('Africa/Lusaka')->format('j F Y'),
            "{$this->org->name}'s higher limit ends today",
        ], $titles);
    }
}
