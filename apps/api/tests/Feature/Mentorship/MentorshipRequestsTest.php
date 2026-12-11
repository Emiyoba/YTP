<?php

namespace Tests\Feature\Mentorship;

use App\Models\User;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Identity\Services\AccountDeletionService;
use App\Modules\Mentorship\Models\MentorAffiliation;
use App\Modules\Mentorship\Models\MentorProfile;
use App\Modules\Mentorship\Models\Mentorship;
use App\Modules\Mentorship\Models\MentorshipBlock;
use App\Modules\Mentorship\Models\MentorshipProfileView;
use App\Modules\Mentorship\Models\MentorshipRequest;
use App\Modules\Mentorship\Models\MentorshipRequestEvent;
use App\Modules\Mentorship\Models\MentorTopic;
use App\Modules\Mentorship\Models\OrganisationMemberPermission as Key;
use App\Modules\Mentorship\Models\OrganisationMentorshipProfile;
use App\Modules\Mentorship\Services\MentorshipRequests;
use App\Modules\Opportunities\Models\Organisation;
use App\Modules\Opportunities\Models\OrganisationMember;
use App\Modules\Opportunities\Notifications\OpportunityNotice;
use App\Modules\Talent\Models\Language;
use App\Modules\Talent\Models\Province;
use App\Modules\Talent\Models\TalentProfile;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Identity\IdentityTestCase;

/** M7.4 (M7_4_PLAN, D-156): discovery, requests, mentorships, profile sharing and blocking. */
class MentorshipRequestsTest extends IdentityTestCase
{
    private string $topic;

    private string $language;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->topic = MentorTopic::active()->value('id');
        $this->language = Language::firstOrCreate(['slug' => 'english'], ['name' => 'English', 'status' => 'active'])->id;
    }

    /* Helpers ---------------------------------------------------------------------------------- */

    private function declared(User $user): User
    {
        $user->forceFill(['mentorship_adult_declared_at' => now()])->save();

        return $user;
    }

    private function mentee(): User
    {
        return $this->declared($this->user('youth'));
    }

    /** A mentor with a published, discoverable profile. */
    private function mentor(string $headline = 'Engineer mentoring graduates', int $capacity = 3, array $profile = [], array $roles = ['mentor']): User
    {
        $mentor = $this->declared($this->user(...$roles));
        $row = MentorProfile::create($profile + ['user_id' => $mentor->id, 'headline' => $headline, 'bio' => str_repeat('Experienced mentor. ', 3),
            'max_active_mentees' => $capacity, 'discoverable' => true]);
        $row->forceFill(['status' => 'published', 'published_at' => now()])->save();
        $row->topics()->sync([$this->topic]);
        $row->languages()->sync([$this->language => ['position' => 0]]);

        return $mentor;
    }

    private function profileOf(User $mentor): MentorProfile
    {
        return MentorProfile::where('user_id', $mentor->id)->firstOrFail();
    }

    /** @param array<string, mixed> $extra */
    private function send(User $mentee, ?User $mentor = null, ?Organisation $org = null, array $extra = []): TestResponse
    {
        return $this->actingAsFresh($mentee)->postJson('/api/v1/mentorship/requests', $extra + array_filter([
            'mentor_profile_id' => $mentor ? $this->profileOf($mentor)->id : null,
            'organisation_id' => $org?->id,
            'objectives' => 'I want to move from my internship into a first engineering job.',
            'frequency' => 'fortnightly', 'duration_months' => 3, 'topics' => [$this->topic],
        ]));
    }

    private function sentId(User $mentee, ?User $mentor = null, ?Organisation $org = null, array $extra = []): string
    {
        return $this->send($mentee, $mentor, $org, $extra)->assertCreated()->json('data.id');
    }

    private function talentProfile(User $user): void
    {
        TalentProfile::forceCreate(['user_id' => $user->id, 'category' => 'graduate', 'availability' => 'immediately', 'province_id' => Province::value('id'),
            'town' => 'Kitwe', 'headline' => 'Civil engineering graduate']);
    }

    /** A verified organisation that offers mentorship, with a published profile and its owner as coordinator. @return array{0: Organisation, 1: User, 2: OrganisationMember} */
    private function organisation(string $mode = 'offers'): array
    {
        $owner = $this->user('employer');
        $org = Organisation::create(['name' => 'Kabwe Mentors', 'type' => 'ngo', 'contact_email' => 'kabwe@example.org']);
        DB::table('organisations')->where('id', $org->id)->update(['verification_status' => 'pending']);
        DB::table('organisations')->where('id', $org->id)->update(['verification_status' => 'verified', 'verified_at' => now(), 'verification_expires_at' => now()->addYear(), 'mentorship_mode' => $mode]);
        $member = OrganisationMember::create(['organisation_id' => $org->id, 'user_id' => $owner->id, 'role' => 'owner', 'joined_at' => now()]);
        Key::create(['organisation_member_id' => $member->id, 'permission' => Key::COORDINATOR, 'granted_by' => $owner->id, 'granted_at' => now()]);
        $profile = OrganisationMentorshipProfile::create(['organisation_id' => $org->id, 'summary' => str_repeat('We mentor young people. ', 3)]);
        $profile->forceFill(['status' => 'published', 'published_at' => now()])->save();
        $profile->topics()->sync([$this->topic]);
        $profile->languages()->sync([$this->language]);

        return [$org->refresh(), $owner, $member];
    }

    private function affiliate(Organisation $org, User $mentor): void
    {
        MentorAffiliation::create(['organisation_id' => $org->id, 'user_id' => $mentor->id, 'status' => 'active', 'invited_at' => now(), 'expires_at' => now()->addDays(14)]);
    }

    private function orgUrl(Organisation $org, string $path = ''): string
    {
        return "/api/v1/employer/organisations/{$org->id}/mentorship/requests{$path}";
    }

    /* Discovery -------------------------------------------------------------------------------- */

    public function test_discovery_needs_the_declaration_and_shows_only_eligible_mentors(): void
    {
        $shown = $this->mentor('Shown mentor');
        $notDiscoverable = $this->mentor('Hidden by choice');
        $this->profileOf($notDiscoverable)->forceFill(['discoverable' => false])->save();
        $paused = $this->mentor('Paused mentor');
        $this->profileOf($paused)->forceFill(['status' => 'paused'])->save();
        $noRole = $this->mentor('No longer a mentor');
        $noRole->roles()->sync([]);
        $suspended = $this->mentor('Suspended account');
        $suspended->forceFill(['status' => User::STATUS_SUSPENDED])->save();

        $undeclared = $this->user('youth');
        $this->actingAsFresh($undeclared)->getJson('/api/v1/mentorship/mentors')->assertJsonValidationErrors('adult_declaration');

        $viewer = $this->mentor('The viewer, also a mentor');
        $list = $this->actingAsFresh($viewer)->getJson('/api/v1/mentorship/mentors')->assertOk();
        $this->assertSame(['Shown mentor'], array_column($list->json('data'), 'headline'));
        $this->actingAsFresh($viewer)->getJson('/api/v1/mentorship/mentors/'.$this->profileOf($paused)->id)->assertNotFound();
        $this->actingAsFresh($viewer)->getJson('/api/v1/mentorship/mentors/'.$this->profileOf($shown)->id)->assertOk()
            ->assertJsonPath('data.availability', 'accepting')->assertJsonPath('data.your_request', null);
    }

    public function test_filters_and_cards_show_no_contact_details(): void
    {
        $match = $this->mentor('Solar engineer', profile: ['experience_band' => '5_to_10']);
        $this->mentor('Accountant');
        $otherTopic = MentorTopic::active()->where('id', '<>', $this->topic)->value('id');
        $this->profileOf($match)->topics()->sync([$this->topic, $otherTopic]);
        $viewer = $this->mentee();

        $this->assertSame(['Solar engineer'], array_column($this->actingAsFresh($viewer)->getJson("/api/v1/mentorship/mentors?topic={$otherTopic}")->json('data'), 'headline'));
        $this->assertSame(['Solar engineer'], array_column($this->actingAsFresh($viewer)->getJson('/api/v1/mentorship/mentors?q=SOLAR')->json('data'), 'headline'));
        $this->assertSame(['Solar engineer'], array_column($this->actingAsFresh($viewer)->getJson('/api/v1/mentorship/mentors?experience=5_to_10')->json('data'), 'headline'));
        $this->actingAsFresh($viewer)->getJson('/api/v1/mentorship/mentors?q=%25')->assertOk()->assertJsonCount(0, 'data');

        $card = $this->actingAsFresh($viewer)->getJson('/api/v1/mentorship/mentors?topic='.$otherTopic)->json('data.0');
        foreach (['email', 'phone', 'user_id', 'availability_rules', 'mentees', 'max_active_mentees'] as $field) {
            $this->assertArrayNotHasKey($field, $card);
        }
        $this->assertStringNotContainsString($match->email, json_encode($card));
    }

    public function test_full_and_not_accepting_mentors_cannot_be_asked(): void
    {
        $mentor = $this->mentor(capacity: 1);
        $first = $this->mentee();
        $accepting = $this->sentId($first, $mentor);
        $this->actingAsFresh($mentor)->postJson("/api/v1/mentorship/requests/{$accepting}/accept")->assertCreated();

        $second = $this->mentee();
        $this->actingAsFresh($second)->getJson('/api/v1/mentorship/mentors/'.$this->profileOf($mentor)->id)->assertJsonPath('data.availability', 'full');
        $this->send($second, $mentor)->assertJsonPath('errors.request.0', MentorshipRequests::NOT_TAKING);

        $closed = $this->mentor('Closed mentor');
        $this->profileOf($closed)->forceFill(['accepting_mentees' => false])->save();
        $this->actingAsFresh($second)->getJson('/api/v1/mentorship/mentors/'.$this->profileOf($closed)->id)->assertJsonPath('data.availability', 'not_accepting');
        $this->send($second, $closed)->assertJsonPath('errors.request.0', MentorshipRequests::NOT_TAKING);
        $this->assertNotContains('Closed mentor', array_column($this->actingAsFresh($second)->getJson('/api/v1/mentorship/mentors?accepting=1')->json('data'), 'headline'));
    }

    public function test_supporting_and_hidden_organisations(): void
    {
        [$offers] = $this->organisation();
        [$supports] = $this->organisation('supports');
        [$hidden] = $this->organisation();
        DB::table('organisations')->where('id', $hidden->id)->update(['suspended_at' => now()]);
        $mentee = $this->mentee();

        $list = $this->actingAsFresh($mentee)->getJson('/api/v1/mentorship/organisations')->assertOk()->json('data');
        $this->assertEqualsCanonicalizing([$offers->id, $supports->id], array_column($list, 'id'));
        $this->actingAsFresh($mentee)->getJson("/api/v1/mentorship/organisations/{$hidden->id}")->assertNotFound();
        $this->send($mentee, org: $hidden)->assertNotFound();
        $this->send($mentee, org: $supports)->assertJsonValidationErrors('request');
        $this->send($mentee, org: $offers)->assertCreated();
    }

    /* Requests to a mentor --------------------------------------------------------------------- */

    public function test_a_mentee_asks_a_mentor_who_accepts(): void
    {
        $mentor = $this->mentor();
        $mentee = $this->mentee();
        $id = $this->sentId($mentee, $mentor, extra: ['message' => 'Hello', 'background' => 'Graduate']);
        Notification::assertSentTo($mentor, OpportunityNotice::class, fn ($n) => $n->kind === 'mentorship_request_received');

        $this->actingAsFresh($mentor)->getJson('/api/v1/mentorship/requests/received')->assertOk()
            ->assertJsonPath('data.0.id', $id)->assertJsonPath('data.0.mentee', $mentee->full_name)->assertJsonPath('data.0.can_answer', true);
        $this->actingAsFresh($mentee)->getJson('/api/v1/mentorship/requests')->assertOk()
            ->assertJsonPath('data.0.status', 'pending')->assertJsonPath('data.0.to.name', $mentor->full_name)->assertJsonPath('limits.waiting', 1);
        // Another mentor cannot open or answer it.
        $other = $this->mentor('Someone else');
        $this->actingAsFresh($other)->getJson("/api/v1/mentorship/requests/{$id}")->assertNotFound();
        $this->actingAsFresh($other)->postJson("/api/v1/mentorship/requests/{$id}/accept")->assertNotFound();

        $this->actingAsFresh($mentor)->postJson("/api/v1/mentorship/requests/{$id}/accept")->assertCreated()
            ->assertJsonPath('data.role', 'mentor')->assertJsonPath('data.other', $mentee->full_name)->assertJsonPath('data.status', 'active');
        Notification::assertSentTo($mentee, OpportunityNotice::class, fn ($n) => $n->kind === 'mentorship_request_accepted');
        $this->actingAsFresh($mentee)->getJson('/api/v1/mentorship/mentorships')->assertJsonPath('data.0.other', $mentor->full_name);
        $this->actingAsFresh($mentor)->getJson('/api/v1/mentorship/mentorships?as=mentor')->assertJsonPath('capacity.used', 1)->assertJsonPath('capacity.max', 3);
        $this->actingAsFresh($mentee)->getJson('/api/v1/mentorship/mentorships?as=mentor')->assertForbidden();
        $this->assertSame(['sent', 'accepted'], MentorshipRequestEvent::where('mentorship_request_id', $id)->orderBy('id')->pluck('event')->all());
        $this->assertSame(1, AuditLog::where('action', 'mentorship.mentorship.started')->count());
        // Asking again while the mentorship is open is refused.
        $this->send($mentee, $mentor)->assertJsonValidationErrors('request');
    }

    public function test_request_rules(): void
    {
        $mentor = $this->mentor();
        $mentee = $this->mentee();
        $this->send($this->user('youth'), $mentor)->assertJsonValidationErrors('adult_declaration');
        $this->send($mentee, $mentor, extra: ['topics' => []])->assertJsonValidationErrors('topics');
        $this->send($mentee, $mentor, extra: ['frequency' => 'daily', 'duration_months' => 12])->assertJsonValidationErrors(['frequency', 'duration_months']);
        $this->send($mentee, $mentor, extra: ['share_talent_profile' => true])->assertJsonValidationErrors('share_talent_profile');
        [$org] = $this->organisation();
        $this->actingAsFresh($mentee)->postJson('/api/v1/mentorship/requests', ['mentor_profile_id' => $this->profileOf($mentor)->id, 'organisation_id' => $org->id,
            'objectives' => str_repeat('x', 30), 'frequency' => 'weekly', 'duration_months' => 1, 'topics' => [$this->topic]])->assertJsonValidationErrors('mentor_profile_id');
        // Never to oneself.
        $this->send($mentor, $mentor)->assertNotFound();

        $id = $this->sentId($mentee, $mentor);
        $this->send($mentee, $mentor)->assertJsonValidationErrors('request');
        $this->actingAsFresh($mentee)->postJson("/api/v1/mentorship/requests/{$id}/withdraw")->assertOk()->assertJsonPath('data.status', 'withdrawn');
        $this->actingAsFresh($mentee)->postJson("/api/v1/mentorship/requests/{$id}/withdraw")->assertNotFound();
        $this->send($mentee, $mentor)->assertCreated();
    }

    public function test_limits_per_mentee_per_mentor_and_per_month(): void
    {
        $mentee = $this->mentee();
        foreach (range(1, 3) as $i) {
            $this->send($mentee, $this->mentor("Mentor {$i}"))->assertCreated();
        }
        $this->send($mentee, $this->mentor('Mentor 4'))->assertJsonValidationErrors('request');

        // 10 a month (K3): earlier requests this month count whatever became of them.
        $busy = $this->mentee();
        foreach (range(1, 10) as $i) {
            $id = $this->sentId($busy, $this->mentor("Monthly {$i}"));
            $this->actingAsFresh($busy)->postJson("/api/v1/mentorship/requests/{$id}/withdraw")->assertOk();
        }
        $eleventh = $this->mentor('Monthly 11');
        $this->send($busy, $eleventh)->assertJsonValidationErrors('request');
        $this->actingAsFresh($busy)->getJson('/api/v1/mentorship/requests')->assertJsonPath('limits.month_left', 0)->assertJsonPath('limits.month_limit', 10);

        // An approved grant raises the person's limit (D-139).
        $officer = $this->user('finance_officer');
        $second = $this->user('finance_officer');
        $grant = $this->actingAsFresh($officer)->postJson('/api/v1/admin/entitlements/grants', [
            'holder' => 'person', 'user_id' => $busy->id, 'feature' => MentorshipRequest::FEATURE, 'source' => 'complimentary', 'value' => 20,
            'starts_on' => now('Africa/Lusaka')->toDateString(), 'ends_on' => now('Africa/Lusaka')->addDays(30)->toDateString(), 'reason' => 'Career fair mentoring drive.',
        ])->assertCreated()->json('data.id');
        $this->actingAsFresh($second)->postJson("/api/v1/admin/entitlements/grants/{$grant}/approve", ['note' => 'Checked against the drive.'])->assertOk();
        $this->send($busy, $eleventh)->assertCreated();

        // 10 waiting per mentor: the mentor shows as full.
        $popular = $this->mentor('Popular');
        foreach (range(1, 10) as $i) {
            $this->send($this->mentee(), $popular)->assertCreated();
        }
        $late = $this->mentee();
        $this->send($late, $popular)->assertJsonPath('errors.request.0', MentorshipRequests::NOT_TAKING);
        $this->actingAsFresh($late)->getJson('/api/v1/mentorship/mentors/'.$this->profileOf($popular)->id)->assertJsonPath('data.availability', 'full');
    }

    public function test_decline_and_expiry(): void
    {
        $mentor = $this->mentor();
        $mentee = $this->mentee();
        $id = $this->sentId($mentee, $mentor);
        $this->actingAsFresh($mentor)->postJson("/api/v1/mentorship/requests/{$id}/decline", ['message' => 'I am full this term.'])->assertOk()->assertJsonPath('data.status', 'declined');
        Notification::assertSentTo($mentee, OpportunityNotice::class, fn ($n) => $n->kind === 'mentorship_request_declined' && str_contains(implode(' ', $n->lines), 'I am full this term.'));
        $this->actingAsFresh($mentor)->postJson("/api/v1/mentorship/requests/{$id}/accept")->assertNotFound();

        $late = $this->sentId($mentee, $mentor);
        $this->travel(MentorshipRequest::WAIT_DAYS)->days();
        $this->travel(1)->minutes();
        $this->actingAsFresh($mentee)->getJson('/api/v1/mentorship/requests')->assertJsonPath('data.0.status', 'expired');
        $this->actingAsFresh($mentor)->postJson("/api/v1/mentorship/requests/{$late}/accept")->assertNotFound();
        $this->artisan('ytp:mentorship-requests-expire')->assertSuccessful();
        $this->assertSame('expired', MentorshipRequest::find($late)->status);
        Notification::assertSentTo($mentee, OpportunityNotice::class, fn ($n) => $n->kind === 'mentorship_request_expired');
        // An expired request does not stop a new one.
        $this->send($mentee, $mentor)->assertCreated();
    }

    public function test_capacity_is_checked_when_accepting(): void
    {
        $mentor = $this->mentor(capacity: 1);
        $a = $this->sentId($this->mentee(), $mentor);
        $b = $this->sentId($this->mentee(), $mentor);
        $this->actingAsFresh($mentor)->postJson("/api/v1/mentorship/requests/{$a}/accept")->assertCreated();
        $this->actingAsFresh($mentor)->postJson("/api/v1/mentorship/requests/{$b}/accept")->assertJsonValidationErrors('request');
        $this->assertSame('pending', MentorshipRequest::find($b)->status);

        // Ending a mentorship frees the place; either person may end it and the other is told.
        $mentorship = Mentorship::firstOrFail();
        $mentee = $mentorship->mentee;
        $this->actingAsFresh($mentee)->postJson("/api/v1/mentorship/mentorships/{$mentorship->id}/end", ['note' => 'Goals met, thank you.'])->assertOk()
            ->assertJsonPath('data.status', 'completed');
        Notification::assertSentTo($mentor, OpportunityNotice::class, fn ($n) => $n->kind === 'mentorship_ended');
        $this->actingAsFresh($mentee)->postJson("/api/v1/mentorship/mentorships/{$mentorship->id}/end")->assertNotFound();
        $this->actingAsFresh($mentor)->postJson("/api/v1/mentorship/requests/{$b}/accept")->assertCreated();
    }

    /* Requests to an organisation (K2) --------------------------------------------------------- */

    public function test_an_organisation_request_is_offered_declined_reoffered_and_accepted(): void
    {
        [$org, $owner] = $this->organisation();
        $mentor = $this->mentor('Affiliated mentor');
        $full = $this->mentor('Full mentor', capacity: 1);
        $this->affiliate($org, $mentor);
        $this->affiliate($org, $full);
        $accepting = $this->sentId($this->mentee(), $full);
        $this->actingAsFresh($full)->postJson("/api/v1/mentorship/requests/{$accepting}/accept")->assertCreated();
        $mentee = $this->mentee();
        $id = $this->sentId($mentee, org: $org);
        Notification::assertSentTo($owner, OpportunityNotice::class, fn ($n) => $n->kind === 'mentorship_request_received');

        $this->actingAsFresh($owner)->getJson($this->orgUrl($org))->assertOk()->assertJsonPath('data.0.mentee', $mentee->full_name);
        $detail = $this->actingAsFresh($owner)->getJson($this->orgUrl($org, "/{$id}"))->assertOk();
        $this->assertSame(['Affiliated mentor'], array_column($detail->json('data.offerable_mentors'), 'headline'));

        $this->actingAsFresh($owner)->postJson($this->orgUrl($org, "/{$id}/offer"), ['mentor_profile_id' => $this->profileOf($full)->id])->assertJsonValidationErrors('mentor_profile_id');
        $this->actingAsFresh($owner)->postJson($this->orgUrl($org, "/{$id}/offer"), ['mentor_profile_id' => $this->profileOf($mentor)->id])->assertOk()
            ->assertJsonPath('data.status', 'offered')->assertJsonPath('data.offered_to', $mentor->full_name);
        Notification::assertSentTo($mentor, OpportunityNotice::class, fn ($n) => $n->kind === 'mentorship_request_offered');
        // The mentee sees that a mentor is considering it, never who.
        $mine = $this->actingAsFresh($mentee)->getJson('/api/v1/mentorship/requests')->assertJsonPath('data.0.stage', 'offered')->assertJsonPath('data.0.to.name', 'Kabwe Mentors');
        $this->assertStringNotContainsString($mentor->full_name, $mine->getContent());
        // A coordinator cannot decline it while a mentor is considering it.
        $this->actingAsFresh($owner)->postJson($this->orgUrl($org, "/{$id}/decline"))->assertJsonValidationErrors('request');

        $this->actingAsFresh($mentor)->getJson('/api/v1/mentorship/requests/received')->assertJsonPath('data.0.offered', true)->assertJsonPath('data.0.organisation', 'Kabwe Mentors');
        $this->actingAsFresh($mentor)->postJson("/api/v1/mentorship/requests/{$id}/decline")->assertOk()->assertJsonPath('data.status', 'pending');
        Notification::assertSentTo($owner, OpportunityNotice::class, fn ($n) => $n->kind === 'mentorship_offer_returned');
        $this->assertNull(MentorshipRequest::find($id)->offered_mentor_id);

        $this->actingAsFresh($owner)->postJson($this->orgUrl($org, "/{$id}/offer"), ['mentor_profile_id' => $this->profileOf($mentor)->id])->assertOk();
        $this->actingAsFresh($mentor)->postJson("/api/v1/mentorship/requests/{$id}/accept")->assertCreated()->assertJsonPath('data.organisation', 'Kabwe Mentors');
        $this->assertSame($org->id, Mentorship::where('mentee_id', $mentee->id)->value('organisation_id'));
        Notification::assertSentTo($mentee, OpportunityNotice::class, fn ($n) => $n->kind === 'mentorship_request_accepted' && str_contains($n->lines[0], $mentor->full_name));
    }

    public function test_organisation_request_rules_lapses_and_the_21_day_end(): void
    {
        [$org, $owner, $ownerMember] = $this->organisation();
        $recruiter = $this->user('employer');
        OrganisationMember::create(['organisation_id' => $org->id, 'user_id' => $recruiter->id, 'role' => 'recruiter', 'joined_at' => now()]);
        $mentor = $this->mentor();
        $this->affiliate($org, $mentor);
        $outsider = $this->mentor('Not affiliated');
        $mentee = $this->mentee();
        $id = $this->sentId($mentee, org: $org);

        $this->actingAsFresh($recruiter)->getJson($this->orgUrl($org))->assertForbidden();
        $this->actingAsFresh($this->user('employer'))->getJson($this->orgUrl($org))->assertNotFound();
        $this->actingAsFresh($owner)->postJson($this->orgUrl($org, "/{$id}/offer"), ['mentor_profile_id' => $this->profileOf($outsider)->id])->assertJsonValidationErrors('mentor_profile_id');
        $this->send($mentee, org: $org)->assertJsonValidationErrors('request');

        // A lapsed offer goes back to the coordinators.
        $this->actingAsFresh($owner)->postJson($this->orgUrl($org, "/{$id}/offer"), ['mentor_profile_id' => $this->profileOf($mentor)->id])->assertOk();
        $this->travel(MentorshipRequest::WAIT_DAYS)->days();
        $this->travel(1)->minutes();
        $this->artisan('ytp:mentorship-requests-expire')->assertSuccessful();
        $row = MentorshipRequest::find($id);
        $this->assertSame(['pending', null], [$row->status, $row->offered_mentor_id]);
        $this->assertSame(['sent', 'offered', 'offer_lapsed'], MentorshipRequestEvent::where('mentorship_request_id', $id)->orderBy('id')->pluck('event')->all());

        // 21 days after sending it ends, whatever stage it is at.
        $this->actingAsFresh($owner)->postJson($this->orgUrl($org, "/{$id}/offer"), ['mentor_profile_id' => $this->profileOf($mentor)->id])->assertOk();
        $this->travel(MentorshipRequest::WAIT_DAYS)->days();
        $this->artisan('ytp:mentorship-requests-expire')->assertSuccessful();
        $this->assertSame('pending', MentorshipRequest::find($id)->status);
        $this->travel(MentorshipRequest::WAIT_DAYS)->days();
        $this->artisan('ytp:mentorship-requests-expire')->assertSuccessful();
        $this->assertSame('expired', MentorshipRequest::find($id)->status);
        Notification::assertSentTo($mentee, OpportunityNotice::class, fn ($n) => $n->kind === 'mentorship_request_expired');

        // A coordinator declines with a message.
        $next = $this->sentId($mentee, org: $org);
        $this->actingAsFresh($owner)->postJson($this->orgUrl($org, "/{$next}/decline"), ['message' => 'We are full until March.'])->assertOk()->assertJsonPath('data.status', 'declined');
        $this->actingAsFresh($mentee)->getJson('/api/v1/mentorship/requests')->assertJsonPath('data.0.decline_message', 'We are full until March.');
        unset($ownerMember);
    }

    /* Sharing the talent profile (K4) ---------------------------------------------------------- */

    public function test_a_shared_profile_is_filtered_recorded_and_only_seen_while_waiting_or_active(): void
    {
        $mentor = $this->mentor();
        $mentee = $this->mentee();
        $this->talentProfile($mentee);
        $id = $this->sentId($mentee, $mentor, extra: ['share_talent_profile' => true]);

        $shown = $this->actingAsFresh($mentor)->getJson("/api/v1/mentorship/requests/{$id}")->assertOk()
            ->assertJsonPath('data.talent_profile.headline', 'Civil engineering graduate')->assertJsonPath('data.talent_profile.self_declared', true);
        $this->assertArrayNotHasKey('email', $shown->json('data.talent_profile'));
        $this->assertArrayNotHasKey('town', $shown->json('data.talent_profile'));
        $this->assertStringNotContainsString($mentee->email, $shown->getContent());
        $this->assertStringNotContainsString('Kitwe', $shown->getContent());
        $this->actingAsFresh($mentee)->getJson('/api/v1/mentorship/profile-views')->assertJsonPath('data.0.by', $mentor->full_name);

        $this->actingAsFresh($mentor)->postJson("/api/v1/mentorship/requests/{$id}/accept")->assertCreated();
        $this->actingAsFresh($mentor)->getJson("/api/v1/mentorship/requests/{$id}")->assertJsonPath('data.talent_profile.headline', 'Civil engineering graduate');
        $mentorship = Mentorship::firstOrFail();
        $this->actingAsFresh($mentor)->postJson("/api/v1/mentorship/mentorships/{$mentorship->id}/end")->assertOk();
        $this->actingAsFresh($mentor)->getJson("/api/v1/mentorship/requests/{$id}")->assertJsonPath('data.talent_profile', null);
        $this->assertSame(2, MentorshipProfileView::count());

        // Not chosen: never shown, nothing recorded.
        $other = $this->mentor('Other');
        $plain = $this->sentId($mentee, $other);
        $this->actingAsFresh($other)->getJson("/api/v1/mentorship/requests/{$plain}")->assertJsonPath('data.talent_profile', null);
        $this->assertSame(2, MentorshipProfileView::count());

        // Coordinators see it while it waits with the organisation; the mentee sees the organisation's name.
        [$org, $owner] = $this->organisation();
        $orgRequest = $this->sentId($mentee, org: $org, extra: ['share_talent_profile' => true]);
        $this->actingAsFresh($owner)->getJson($this->orgUrl($org, "/{$orgRequest}"))->assertJsonPath('data.talent_profile.headline', 'Civil engineering graduate');
        $this->actingAsFresh($mentee)->getJson('/api/v1/mentorship/profile-views')->assertJsonPath('data.0.by', 'Kabwe Mentors');
    }

    /* Blocking (K5) ---------------------------------------------------------------------------- */

    public function test_blocking_hides_cancels_and_ends_without_telling_anyone(): void
    {
        $mentor = $this->mentor();
        $mentee = $this->mentee();
        $request = $this->sentId($mentee, $mentor);
        Notification::fake();

        $this->actingAsFresh($mentee)->postJson('/api/v1/mentorship/blocks', ['from' => 'mentor_profile', 'id' => $this->profileOf($mentor)->id])->assertCreated();
        $this->assertSame(['cancelled', 'blocked'], [MentorshipRequest::find($request)->status, MentorshipRequest::find($request)->cancel_reason]);
        $this->actingAsFresh($mentee)->getJson('/api/v1/mentorship/mentors')->assertJsonCount(0, 'data');
        $this->send($mentee, $mentor)->assertJsonPath('errors.request.0', MentorshipRequests::NOT_TAKING);
        // It works both ways; the mentor cannot find the mentee either, and is never told.
        $this->assertTrue(MentorshipBlock::between($mentor->id, $mentee->id));
        $this->actingAsFresh($mentor)->getJson('/api/v1/mentorship/blocks')->assertJsonCount(0, 'data');
        Notification::assertNothingSent();

        $blocks = $this->actingAsFresh($mentee)->getJson('/api/v1/mentorship/blocks')->assertJsonPath('data.0.name', $mentor->full_name);
        $this->actingAsFresh($mentee)->deleteJson('/api/v1/mentorship/blocks/'.$blocks->json('data.0.id'))->assertNoContent();
        $this->actingAsFresh($mentee)->getJson('/api/v1/mentorship/mentors')->assertJsonCount(1, 'data');
        $this->assertSame('cancelled', MentorshipRequest::find($request)->status);

        // A mentor blocks a mentee from an open mentorship: it ends, and the mentee sees only that it ended.
        $id = $this->sentId($mentee, $mentor);
        $this->actingAsFresh($mentor)->postJson("/api/v1/mentorship/requests/{$id}/accept")->assertCreated();
        $mentorship = Mentorship::where('status', 'active')->firstOrFail();
        $this->actingAsFresh($mentor)->postJson('/api/v1/mentorship/blocks', ['from' => 'mentorship', 'id' => $mentorship->id])->assertCreated();
        $seen = $this->actingAsFresh($mentee)->getJson('/api/v1/mentorship/mentorships')->assertJsonPath('data.0.status', 'cancelled')->assertJsonPath('data.0.ended_by_you', false);
        $this->assertStringNotContainsString('blocked', $seen->getContent());
        Notification::assertNotSentTo($mentee, OpportunityNotice::class, fn ($n) => $n->kind === 'mentorship_ended');
        // Someone the person cannot see cannot be blocked.
        $this->actingAsFresh($this->mentee())->postJson('/api/v1/mentorship/blocks', ['from' => 'mentorship', 'id' => $mentorship->id])->assertNotFound();
    }

    public function test_blocking_returns_an_organisation_offer_and_hides_the_mentor_from_offers(): void
    {
        [$org, $owner] = $this->organisation();
        $mentor = $this->mentor();
        $this->affiliate($org, $mentor);
        $mentee = $this->mentee();
        $id = $this->sentId($mentee, org: $org);
        $this->actingAsFresh($owner)->postJson($this->orgUrl($org, "/{$id}/offer"), ['mentor_profile_id' => $this->profileOf($mentor)->id])->assertOk();

        $this->actingAsFresh($mentor)->postJson('/api/v1/mentorship/blocks', ['from' => 'request', 'id' => $id])->assertCreated();
        $this->assertSame('pending', MentorshipRequest::find($id)->status);
        $this->actingAsFresh($owner)->getJson($this->orgUrl($org, "/{$id}"))->assertJsonCount(0, 'data.offerable_mentors');
        // The mentee cannot block a mentor an organisation has not named to them.
        $this->actingAsFresh($mentee)->postJson('/api/v1/mentorship/blocks', ['from' => 'request', 'id' => $id])->assertNotFound();
    }

    /* Role loss (K7), deletion and the data download ------------------------------------------- */

    public function test_losing_the_mentor_role_cancels_requests_and_ends_mentorships(): void
    {
        [$org, $owner] = $this->organisation();
        $mentor = $this->mentor();
        $this->affiliate($org, $mentor);
        $active = $this->mentee();
        $accepting = $this->sentId($active, $mentor);
        $this->actingAsFresh($mentor)->postJson("/api/v1/mentorship/requests/{$accepting}/accept")->assertCreated();
        $waiting = $this->sentId($this->mentee(), $mentor);
        $offered = $this->sentId($this->mentee(), org: $org);
        $this->actingAsFresh($owner)->postJson($this->orgUrl($org, "/{$offered}/offer"), ['mentor_profile_id' => $this->profileOf($mentor)->id])->assertOk();

        $this->actingAsFresh($this->user('iaz_admin'))->putJson("/api/v1/admin/users/{$mentor->id}/roles", ['roles' => ['youth']])->assertOk();
        $this->assertSame(['cancelled', 'role_removed'], [MentorshipRequest::find($waiting)->status, MentorshipRequest::find($waiting)->cancel_reason]);
        $this->assertSame('pending', MentorshipRequest::find($offered)->status);
        $mentorship = Mentorship::where('mentee_id', $active->id)->firstOrFail();
        $this->assertSame(['cancelled', 'role_removed'], [$mentorship->status, $mentorship->end_reason]);
        Notification::assertSentTo($active, OpportunityNotice::class, fn ($n) => $n->kind === 'mentorship_ended' && ! str_contains(implode(' ', $n->lines), 'role'));
    }

    public function test_data_download_and_account_deletion(): void
    {
        $mentor = $this->mentor(roles: ['mentor', 'youth']);
        $mentee = $this->mentee();
        $this->talentProfile($mentee);
        $id = $this->sentId($mentee, $mentor, extra: ['share_talent_profile' => true]);
        $this->actingAsFresh($mentor)->getJson("/api/v1/mentorship/requests/{$id}")->assertOk();
        $this->actingAsFresh($mentor)->postJson("/api/v1/mentorship/requests/{$id}/accept")->assertCreated();
        $blocked = $this->mentor('Blocked', roles: ['mentor', 'youth']);
        $this->actingAsFresh($mentee)->postJson('/api/v1/mentorship/blocks', ['from' => 'mentor_profile', 'id' => $this->profileOf($blocked)->id])->assertCreated();

        $export = $this->actingAsFresh($mentee)->getJson('/api/v1/me/data-export')->assertOk();
        $export->assertJsonPath('mentorship.requests_sent.0.to', $mentor->full_name)->assertJsonPath('mentorship.requests_sent.0.status', 'accepted')
            ->assertJsonPath('mentorship.mentorships.0.with', $mentor->full_name)->assertJsonPath('mentorship.shared_profile_views.0.by', $mentor->full_name)
            ->assertJsonPath('mentorship.blocks_made.0.blocked', $blocked->full_name);
        $this->actingAsFresh($mentor)->getJson('/api/v1/me/data-export')->assertOk()
            ->assertJsonPath('mentorship.requests_received.0.from', $mentee->full_name)->assertJsonPath('mentorship.mentorships.0.role', 'mentor');
        // Blocks against a person are never in their download.
        $this->assertSame([], $this->actingAsFresh($blocked)->getJson('/api/v1/me/data-export')->json('mentorship.blocks_made'));

        // The mentor's account goes: the mentee keeps the mentorship as "Deleted account" and is told.
        app(AccountDeletionService::class)->delete($mentor);
        $this->actingAsFresh($mentee)->getJson('/api/v1/mentorship/mentorships')->assertJsonPath('data.0.other', 'Deleted account')
            ->assertJsonPath('data.0.status', 'cancelled');
        Notification::assertSentTo($mentee, OpportunityNotice::class, fn ($n) => $n->kind === 'mentorship_ended');
        $this->assertSame(1, MentorshipProfileView::whereNull('viewer_id')->count());

        // The mentee's account goes: their requests, views and blocks go with it.
        app(AccountDeletionService::class)->delete($mentee);
        $this->assertSame(0, MentorshipRequest::count() + MentorshipProfileView::count() + MentorshipBlock::count() + MentorshipRequestEvent::count());
        $this->assertSame(1, Mentorship::whereNull('mentor_id')->whereNull('mentee_id')->count());
    }

    /* Database guards -------------------------------------------------------------------------- */

    public function test_database_guards_and_no_location_columns(): void
    {
        $mentor = $this->mentor();
        $mentee = $this->mentee();
        $id = $this->sentId($mentee, $mentor);
        $refused = function (callable $statement): void {
            try {
                DB::transaction($statement);
                $this->fail('The database allowed it');
            } catch (QueryException) {
                $this->assertTrue(true);
            }
        };

        $refused(fn () => Mentorship::create(['mentor_id' => $mentor->id, 'mentee_id' => $mentor->id, 'status' => 'active', 'started_at' => now()]));
        Mentorship::create(['mentor_id' => $mentor->id, 'mentee_id' => $mentee->id, 'status' => 'active', 'started_at' => now()]);
        $refused(fn () => Mentorship::create(['mentor_id' => $mentor->id, 'mentee_id' => $mentee->id, 'status' => 'paused', 'started_at' => now()]));
        $refused(fn () => DB::table('mentorships')->update(['mentor_id' => null]));
        $refused(fn () => DB::table('mentorship_request_events')->where('mentorship_request_id', $id)->update(['event' => 'changed']));
        $refused(fn () => DB::table('mentorship_request_events')->where('mentorship_request_id', $id)->delete());
        $refused(fn () => DB::table('mentorship_requests')->where('id', $id)->update(['organisation_id' => Organisation::create(['name' => 'X', 'type' => 'ngo', 'contact_email' => 'x@example.org'])->id]));
        $refused(fn () => DB::table('mentorship_requests')->where('id', $id)->update(['status' => 'offered']));
        $refused(fn () => DB::table('mentorship_blocks')->insert(['id' => (string) Str::uuid(), 'blocker_id' => $mentee->id, 'blocked_id' => $mentee->id, 'created_at' => now()]));

        foreach (['mentorship_requests', 'mentorships', 'mentorship_blocks', 'mentorship_request_events', 'mentorship_profile_views'] as $table) {
            foreach (['address', 'location', 'town', 'province_id', 'phone', 'email', 'date_of_birth', 'nrc', 'gender', 'meeting_link'] as $column) {
                $this->assertFalse(Schema::hasColumn($table, $column), "{$table}.{$column}");
            }
        }
        $this->assertSame(['person', 'limit', 10, 'month'], array_values((array) DB::table('entitlement_definitions')->where('code', 'mentorship.requests')->first(['subject', 'kind', 'free_value', 'period'])));
    }
}
