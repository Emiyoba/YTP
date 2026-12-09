<?php

namespace Tests\Feature\Opportunities;

use App\Models\User;
use App\Modules\Opportunities\Models\OpportunityReport;
use App\Modules\Opportunities\Models\OrganisationMember;
use App\Modules\Opportunities\Models\TalentInvitation;
use App\Modules\Opportunities\Models\TalentProfileView;
use App\Modules\Opportunities\Services\TalentDiscovery;
use App\Modules\Talent\Models\ConsentRecord;
use App\Modules\Talent\Models\Province;
use App\Modules\Talent\Models\Skill;
use App\Modules\Talent\Models\TalentProfile;
use App\Modules\Talent\Moderation\Models\ContentRestriction;
use App\Modules\Talent\Support\TermKey;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Documents\DocumentsTestCase;

/**
 * M3.7 (D-102, D-112, M3_PLAN §M3.7): employer talent discovery, consented profiles only.
 * Members of verified organisations find discoverable profiles with the current consent version,
 * see only third-party content labelled self-declared, and invite through the young person, who sees
 * every opening (organisation and date) and decides about every invitation.
 */
class TalentDiscoveryTest extends DocumentsTestCase
{
    private User $owner;

    private string $org;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = User::factory()->withRoles('employer')->create();
        $this->org = $this->organisation($this->owner, 'Copperbelt Solar Ltd');
    }

    private function organisation(User $owner, string $name, bool $verified = true): string
    {
        $id = $this->actingAsFresh($owner)->postJson('/api/v1/employer/organisations', ['name' => $name, 'type' => 'company', 'contact_email' => 'hiring@'.Str::slug($name).'.example'])
            ->assertCreated()->json('data.id');
        if ($verified) {
            DB::table('organisations')->where('id', $id)->update(['verification_status' => 'pending']);
            DB::table('organisations')->where('id', $id)->update(['verification_status' => 'verified', 'verified_at' => now(), 'verification_expires_at' => now()->addYear()]);
        }

        return $id;
    }

    private function url(string $suffix = '', ?string $org = null): string
    {
        return '/api/v1/employer/organisations/'.($org ?? $this->org).'/talent'.$suffix;
    }

    private function posting(?User $by = null, bool $publish = true): string
    {
        $by ??= $this->owner;
        $id = $this->actingAsFresh($by)->postJson("/api/v1/employer/organisations/{$this->org}/postings", [
            'type' => 'job', 'title' => 'Solar technician '.Str::random(4), 'description' => 'Install systems.', 'responsibilities' => 'Install panels.',
            'requirements' => 'A certificate.', 'experience_level' => 'entry', 'province_id' => Province::where('slug', 'copperbelt')->value('id'),
            'work_arrangement' => 'on_site', 'employment_type' => 'full_time', 'openings' => 1,
            'closing_date' => now('Africa/Lusaka')->addDays(30)->toDateString(),
        ])->assertCreated()->json('data.id');
        if ($publish) {
            $this->actingAsFresh($by)->postJson("/api/v1/employer/organisations/{$this->org}/postings/{$id}/publish", ['confirm_no_fees' => true])->assertOk();
        }

        return $id;
    }

    /** A young person with a saved profile; discoverable with the current consent unless told otherwise. */
    private function candidate(array $profile = [], bool $discoverable = true): User
    {
        $user = $this->youth();
        $this->saveProfile($user, $profile)->assertSuccessful();
        if ($discoverable) {
            $this->grantConsent()->assertOk();
        }

        return $user;
    }

    private function profileId(User $user): string
    {
        return TalentProfile::where('user_id', $user->id)->value('id');
    }

    private function addSkill(User $user, array $data): void
    {
        $this->actingAsFresh($user)->postJson('/api/v1/me/talent/skills', $data + ['proficiency' => 'advanced'])->assertCreated();
    }

    private function recruiter(): User
    {
        $user = User::factory()->withRoles('employer')->create();
        OrganisationMember::create(['organisation_id' => $this->org, 'user_id' => $user->id, 'role' => 'recruiter']);

        return $user;
    }

    /** @return list<string> the profile ids found */
    private function found(string $query = ''): array
    {
        return $this->actingAsFresh($this->owner)->getJson($this->url($query))->assertOk()->json('data.*.id');
    }

    public function test_only_members_of_verified_organisations_that_are_not_suspended_can_search(): void
    {
        $this->actingAsFresh($this->owner)->getJson($this->url())->assertOk();
        $this->actingAsFresh($this->recruiter())->getJson($this->url())->assertOk();

        $outsider = User::factory()->withRoles('employer')->create();
        $this->actingAsFresh($outsider)->getJson($this->url())->assertNotFound();
        $this->actingAsFresh($this->youth())->getJson($this->url())->assertForbidden();

        $unverified = $this->organisation($outsider, 'Kafue Traders', false);
        $this->actingAsFresh($outsider)->getJson($this->url('', $unverified))->assertForbidden();

        DB::table('organisations')->where('id', $this->org)->update(['suspended_at' => now()]);
        $this->actingAsFresh($this->owner)->getJson($this->url())->assertForbidden();
        DB::table('organisations')->where('id', $this->org)->update(['suspended_at' => null, 'verified_at' => now()->subYears(2), 'verification_expires_at' => now()->subDay()]);
        $this->actingAsFresh($this->owner)->getJson($this->url())->assertForbidden();
    }

    public function test_only_discoverable_profiles_with_the_current_consent_are_found_and_withdrawal_is_immediate(): void
    {
        $found = $this->candidate();
        $private = $this->candidate(discoverable: false);

        // Agreed to version 1 only ("employers that IAZ has verified"): it does not carry over.
        $old = $this->candidate(discoverable: false);
        ConsentRecord::create(['user_id' => $old->id, 'purpose' => 'employer_discovery', 'policy_version' => '1',
            'policy_text_sha256' => str_repeat('a', 64), 'action' => 'granted', 'channel' => 'web']);
        DB::table('talent_profiles')->where('user_id', $old->id)->update(['visibility' => 'discoverable']);
        $this->actingAsFresh($old)->getJson('/api/v1/me/privacy')->assertOk()
            ->assertJsonPath('consent.current_policy_accepted', false)->assertJsonPath('findable', false);

        $suspended = $this->candidate();
        $suspended->forceFill(['status' => 'suspended', 'suspended_at' => now()])->save();

        $this->assertSame([$this->profileId($found)], $this->found());
        $this->actingAsFresh($this->owner)->postJson($this->url('/'.$this->profileId($old).'/open'))->assertNotFound();
        $this->actingAsFresh($this->owner)->postJson($this->url('/'.$this->profileId($private).'/open'))->assertNotFound();

        // Agreeing to the current version makes the profile findable; withdrawing removes it at once.
        $this->actingAsFresh($old);
        $this->grantConsent()->assertOk()->assertJsonPath('findable', true);
        $this->assertSame(2, ConsentRecord::where('user_id', $old->id)->where('action', 'granted')->count());
        $this->assertEqualsCanonicalizing([$this->profileId($found), $this->profileId($old)], $this->found());

        $this->actingAsFresh($found)->putJson('/api/v1/me/privacy', ['visibility' => 'private'])->assertOk();
        $this->assertSame([$this->profileId($old)], $this->found());
        $this->actingAsFresh($this->owner)->postJson($this->url('/'.$this->profileId($found).'/open'))->assertNotFound();
    }

    public function test_search_matches_skills_and_wording_province_availability_and_education_level(): void
    {
        $excel = Skill::where('slug', 'microsoft-excel')->firstOrFail();
        $analyst = $this->candidate(['province_id' => Province::where('slug', 'lusaka')->value('id'), 'availability' => 'immediately']);
        $this->addSkill($analyst, ['skill_id' => $excel->id]);
        $this->addSkill($analyst, ['custom_name' => 'Kapenta drying']);
        DB::table('talent_education')->insert(['id' => (string) Str::uuid7(), 'user_id' => $analyst->id, 'level' => 'bachelors',
            'institution_name' => 'University of Zambia', 'qualification' => 'BSc Statistics', 'start_date' => '2019-01-01', 'end_date' => '2023-01-01', 'status' => 'completed']);

        $other = $this->candidate(['province_id' => Province::where('slug', 'copperbelt')->value('id'), 'availability' => 'within_3_months']);
        $this->addSkill($other, ['custom_name' => 'Hidden wording']);
        ContentRestriction::create(['kind' => 'skill', 'term_key' => TermKey::of('Hidden wording'), 'reason' => 'abusive', 'status' => 'active', 'restricted_at' => now()]);

        $a = $this->profileId($analyst);
        $b = $this->profileId($other);
        $this->assertEqualsCanonicalizing([$a, $b], $this->found());
        $this->assertSame([$a], $this->found('?q=excel'));
        $this->assertSame([$a], $this->found('?q=KAPENTA'));
        $this->assertSame([], $this->found('?q=hidden'), 'Restricted wording never matches');
        $this->assertSame([$a], $this->found('?skill_id='.$excel->id));
        $this->assertSame([$b], $this->found('?province_id='.Province::where('slug', 'copperbelt')->value('id')));
        $this->assertSame([$a], $this->found('?availability=immediately'));
        $this->assertSame([$a], $this->found('?education_level=bachelors'));
        $this->assertSame([], $this->found('?education_level=masters'));
        $this->actingAsFresh($this->owner)->getJson($this->url('?availability=soon'))->assertJsonValidationErrors('availability');

        $card = collect($this->actingAsFresh($this->owner)->getJson($this->url())->json('data'))->firstWhere('id', $b);
        $this->assertSame([], $card['top_skills'], 'Restricted wording is not shown');
        $this->assertTrue($card['self_declared']);
        $this->assertArrayNotHasKey('email', $card);
    }

    public function test_opening_a_profile_shows_third_party_content_without_contact_details_and_is_shown_to_the_young_person(): void
    {
        $person = $this->candidate();
        $this->addSkill($person, ['custom_name' => 'Hidden wording']);
        $this->addSkill($person, ['custom_name' => 'Solar wiring']);
        ContentRestriction::create(['kind' => 'skill', 'term_key' => TermKey::of('Hidden wording'), 'reason' => 'abusive', 'status' => 'active', 'restricted_at' => now()]);
        $recruiter = $this->recruiter();

        $data = $this->actingAsFresh($recruiter)->postJson($this->url('/'.$this->profileId($person).'/open'))->assertOk()->json('data');
        $this->assertTrue($data['profile']['self_declared']);
        $this->assertSame('Junior data analyst', $data['profile']['headline']);
        $this->assertSame(['Data analyst', 'Monitoring and evaluation'], $data['profile']['career_interests']);
        $this->assertSame(['Solar wiring'], array_column($data['sections']['skills'], 'name'));
        $this->assertArrayNotHasKey('referees', $data['sections']);
        $json = json_encode($data);
        $this->assertStringNotContainsString($person->email, $json);
        $this->assertStringNotContainsString('consent', $json);
        $this->assertSame(1, TalentProfileView::where('subject_user_id', $person->id)->where('viewer_id', $recruiter->id)->count());

        $views = $this->actingAsFresh($person)->getJson('/api/v1/me/profile-views')->assertOk()->json('data');
        $this->assertSame(['Copperbelt Solar Ltd'], array_column($views, 'organisation'));
        $this->assertStringNotContainsString($recruiter->email, json_encode($views));
        $this->assertStringNotContainsString($recruiter->first_name, json_encode($views));

        // Another young person sees none of it; the person cannot open their own profile as an employer.
        $this->actingAsFresh($this->youth())->getJson('/api/v1/me/profile-views')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_invitations_go_to_open_postings_of_the_organisation_once_per_person(): void
    {
        $person = $this->candidate();
        $profile = $this->profileId($person);
        $posting = $this->posting();
        $draft = $this->posting(publish: false);

        $this->actingAsFresh($this->owner)->postJson($this->url("/{$profile}/invitations"), ['posting_id' => $draft])->assertJsonValidationErrors('posting_id');
        $this->actingAsFresh($this->owner)->postJson($this->url("/{$profile}/invitations"), ['posting_id' => $posting, 'message' => "We liked\u{0007} your profile."])
            ->assertCreated()->assertJsonPath('data.invitations_left_today', TalentInvitation::DAILY_LIMIT - 1);
        $this->actingAsFresh($this->owner)->postJson($this->url("/{$profile}/invitations"), ['posting_id' => $posting])->assertJsonValidationErrors('posting_id');
        $this->assertSame('We liked your profile.', TalentInvitation::sole()->message, 'Control characters are removed (plain text)');
        // M3.8: the young person is told, in the talent workspace only.
        $notices = $this->actingAsFresh($person)->getJson('/api/v1/me/notifications?workspace=talent')->assertOk()->json('data');
        $this->assertSame([['talent_invitation', 'Copperbelt Solar Ltd invites you to apply', '/app/talent/jobs']], array_map(fn ($n) => [$n['kind'], $n['title'], $n['link']], $notices));

        // Recruiters invite only to postings they created.
        $recruiter = $this->recruiter();
        $ownersPosting = $this->posting();
        $this->actingAsFresh($recruiter)->postJson($this->url("/{$profile}/invitations"), ['posting_id' => $ownersPosting])->assertJsonValidationErrors('posting_id');
        $recruitersPosting = $this->posting($recruiter);
        $this->actingAsFresh($recruiter)->postJson($this->url("/{$profile}/invitations"), ['posting_id' => $recruitersPosting])->assertCreated();

        // Another organisation's posting is refused, and a private profile cannot be invited.
        $private = $this->candidate(discoverable: false);
        $this->actingAsFresh($this->owner)->postJson($this->url('/'.$this->profileId($private).'/invitations'), ['posting_id' => $posting])->assertNotFound();

        $opened = $this->actingAsFresh($this->owner)->postJson($this->url("/{$profile}/open"))->assertOk()->json('data');
        $this->assertSame([[$recruitersPosting, 'sent'], [$posting, 'sent']], array_map(fn ($i) => [$i['posting_id'], $i['status']], $opened['invitations']));
    }

    public function test_the_young_person_sees_declines_and_applying_answers_the_invitation(): void
    {
        $person = $this->candidate();
        $profile = $this->profileId($person);
        $first = $this->posting();
        $second = $this->posting();
        foreach ([$first, $second] as $posting) {
            $this->actingAsFresh($this->owner)->postJson($this->url("/{$profile}/invitations"), ['posting_id' => $posting])->assertCreated();
        }

        $list = $this->actingAsFresh($person)->getJson('/api/v1/me/talent-invitations')->assertOk()->json('data');
        $this->assertCount(2, $list);
        $this->assertSame('Copperbelt Solar Ltd', $list[0]['organisation']['name']);
        $this->assertTrue($list[0]['posting']['accepting_applications']);

        $one = TalentInvitation::where('posting_id', $first)->value('id');
        $this->actingAsFresh($person)->postJson("/api/v1/me/talent-invitations/{$one}/decline")->assertOk()->assertJsonPath('data.status', 'declined');
        $this->actingAsFresh($person)->postJson("/api/v1/me/talent-invitations/{$one}/decline")->assertJsonValidationErrors('invitation');
        $this->actingAsFresh($this->youth())->postJson("/api/v1/me/talent-invitations/{$one}/decline")->assertNotFound();

        TalentDiscovery::markApplied($person, $second);
        $this->assertSame(['declined', 'applied'], [TalentInvitation::where('posting_id', $first)->value('status'), TalentInvitation::where('posting_id', $second)->value('status')]);
    }

    public function test_an_organisation_sends_at_most_twenty_invitations_a_day(): void
    {
        $posting = $this->posting();
        $people = User::factory()->count(TalentInvitation::DAILY_LIMIT)->create();
        foreach ($people as $user) {
            DB::table('talent_invitations')->insert(['id' => (string) Str::uuid7(), 'organisation_id' => $this->org, 'posting_id' => $posting,
                'user_id' => $user->id, 'status' => 'sent', 'created_at' => now()->subHours(2), 'updated_at' => now()]);
        }
        $person = $this->candidate();
        $this->actingAsFresh($this->owner)->postJson($this->url('/'.$this->profileId($person).'/invitations'), ['posting_id' => $posting])
            ->assertJsonValidationErrors('posting_id');
        $this->assertSame(0, (int) $this->actingAsFresh($this->owner)->postJson($this->url('/'.$this->profileId($person).'/open'))->json('data.invitations_left_today'));

        $this->travel(23)->hours(); // the earlier 20 were sent 2 hours ago: now 25 hours ago
        $this->actingAsFresh($this->owner)->postJson($this->url('/'.$this->profileId($person).'/invitations'), ['posting_id' => $posting])->assertCreated();
    }

    /** Sends the given number of invitations at once, directly, as if made earlier. */
    private function sent(string $posting, int $count): void
    {
        foreach (User::factory()->count($count)->create() as $user) {
            DB::table('talent_invitations')->insert(['id' => (string) Str::uuid7(), 'organisation_id' => $this->org, 'posting_id' => $posting,
                'user_id' => $user->id, 'status' => 'sent', 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    /** M5a pilot (D-139, §5 change 1): the limit is still any rolling 24 hours, so midnight changes nothing. */
    public function test_the_invitation_limit_does_not_reset_at_midnight(): void
    {
        $this->travelTo(Carbon::parse(now('Africa/Lusaka')->addDay()->toDateString().' 23:50', 'Africa/Lusaka'));
        $posting = $this->posting();
        $this->sent($posting, TalentInvitation::DAILY_LIMIT);
        $person = $this->candidate();
        $this->travel(20)->minutes(); // 00:10 the next day in Lusaka
        $this->actingAsFresh($this->owner)->postJson($this->url('/'.$this->profileId($person).'/invitations'), ['posting_id' => $posting])
            ->assertJsonValidationErrors(['posting_id' => 'Your organisation has sent 20 invitations in the last 24 hours. Try again later, or ask YTP for a higher limit.']);
        $this->assertSame(1, DB::table('entitlement_refusals')->where('organisation_id', $this->org)->count());
    }

    /** M5a pilot: a grant raises the limit; when it ends the message names it (M5a §1). */
    public function test_a_grant_raises_the_invitation_limit_and_its_end_is_named(): void
    {
        $officer = User::factory()->withRoles('finance_officer')->create();
        $second = User::factory()->withRoles('finance_officer')->create();
        $grant = $this->actingAsFresh($officer)->postJson('/api/v1/admin/entitlements/grants', [
            'holder' => 'organisation', 'organisation_id' => $this->org, 'feature' => TalentInvitation::FEATURE, 'source' => 'complimentary', 'value' => 22,
            'starts_on' => now('Africa/Lusaka')->toDateString(), 'ends_on' => now('Africa/Lusaka')->addDays(2)->toDateString(), 'reason' => 'Pilot for the graduate fair.',
        ])->assertCreated()->json('data.id');
        $this->actingAsFresh($second)->postJson("/api/v1/admin/entitlements/grants/{$grant}/approve", ['note' => 'Agreed at the fair planning meeting.'])->assertOk();

        $posting = $this->posting();
        $this->sent($posting, TalentInvitation::DAILY_LIMIT);
        $person = $this->candidate();
        $opened = $this->actingAsFresh($this->owner)->postJson($this->url('/'.$this->profileId($person).'/open'))->assertOk();
        $this->assertSame(2, $opened->json('data.invitations_left_today'));
        $this->assertSame(22, $opened->json('data.invitation_allowance.value'));
        $this->assertSame('complimentary', $opened->json('data.invitation_allowance.grant.source'));
        $this->actingAsFresh($this->recruiter())->postJson($this->url('/'.$this->profileId($person).'/invitations'), ['posting_id' => $posting])->assertJsonValidationErrors('posting_id');
        $this->actingAsFresh($this->owner)->postJson($this->url('/'.$this->profileId($person).'/invitations'), ['posting_id' => $posting])
            ->assertCreated()->assertJsonPath('data.invitations_left_today', 1)->assertJsonPath('data.invitation_allowance.left', 1);

        // The grant ends; invitations already sent stay; the next one is refused naming the ended grant.
        $this->travel(3)->days();
        $this->sent($posting, TalentInvitation::DAILY_LIMIT);
        $another = $this->candidate();
        $date = now('Africa/Lusaka')->subDays(1)->format('j F Y');
        $this->actingAsFresh($this->owner)->postJson($this->url('/'.$this->profileId($another).'/invitations'), ['posting_id' => $posting])
            ->assertJsonValidationErrors(['posting_id' => "Your higher limit ended on {$date}; your organisation is back to 20 invitations in any 24 hours and has sent them all. Try again later, or ask YTP for a higher limit."]);
        $this->assertSame(1, TalentInvitation::where('user_id', $person->id)->count());
    }

    public function test_a_reported_invitation_reaches_the_moderation_queue_with_what_was_sent(): void
    {
        $person = $this->candidate();
        $this->actingAsFresh($this->owner)->postJson($this->url('/'.$this->profileId($person).'/invitations'), ['posting_id' => $this->posting(), 'message' => 'Pay K200 to secure your place.'])->assertCreated();
        $invitation = TalentInvitation::sole();

        $this->actingAsFresh($this->youth())->postJson("/api/v1/me/talent-invitations/{$invitation->id}/report", ['reason' => 'fraud'])->assertNotFound();
        $this->actingAsFresh($person)->postJson("/api/v1/me/talent-invitations/{$invitation->id}/report", ['reason' => 'other'])->assertJsonValidationErrors('details');
        $this->actingAsFresh($person)->postJson("/api/v1/me/talent-invitations/{$invitation->id}/report", ['reason' => 'asks_for_money'])->assertCreated();
        $report = OpportunityReport::sole();
        $this->assertSame([$this->org, null, $invitation->id], [$report->organisation_id, $report->posting_id, $report->invitation_id]);

        $target = $this->actingAsFresh(User::factory()->withRoles('iaz_admin')->create())
            ->getJson("/api/v1/admin/opportunity-moderation/target?organisation_id={$this->org}")->assertOk()->json('data');
        $this->assertSame('Pay K200 to secure your place.', $target['reports'][0]['invitation']['message']);
        $this->assertStringNotContainsString($person->email, json_encode($target));
    }

    public function test_database_guards_protect_views_and_invitations(): void
    {
        $person = $this->candidate();
        $draft = $this->posting(publish: false);
        $insert = fn (string $posting) => DB::transaction(fn () => DB::table('talent_invitations')->insert(['id' => (string) Str::uuid7(),
            'organisation_id' => $this->org, 'posting_id' => $posting, 'user_id' => $person->id, 'status' => 'sent', 'created_at' => now(), 'updated_at' => now()]));

        $this->assertDatabaseRefuses(fn () => $insert($draft), 'open, published postings');

        $other = $this->organisation(User::factory()->withRoles('employer')->create(), 'Kafue Traders');
        $posting = $this->posting();
        $this->assertDatabaseRefuses(fn () => DB::transaction(fn () => DB::table('talent_invitations')->insert(['id' => (string) Str::uuid7(),
            'organisation_id' => $other, 'posting_id' => $posting, 'user_id' => $person->id, 'status' => 'sent', 'created_at' => now(), 'updated_at' => now()])), 'same organisation');

        $insert($posting);
        $this->assertDatabaseRefuses(fn () => DB::transaction(fn () => DB::table('talent_invitations')->update(['message' => 'Changed'])), 'cannot be edited');
        DB::table('talent_invitations')->update(['status' => 'declined', 'responded_at' => now()]);
        $this->assertDatabaseRefuses(fn () => DB::transaction(fn () => DB::table('talent_invitations')->update(['status' => 'applied'])), 'answered invitation');

        TalentProfileView::create(['organisation_id' => $this->org, 'subject_user_id' => $person->id, 'viewer_id' => $this->owner->id]);
        $this->assertDatabaseRefuses(fn () => DB::transaction(fn () => DB::table('talent_profile_views')->update(['organisation_id' => $other])), 'cannot change');
    }

    private function assertDatabaseRefuses(callable $statement, string $message): void
    {
        try {
            $statement();
            $this->fail("The database allowed it (expected: {$message})");
        } catch (QueryException $e) {
            $this->assertStringContainsString($message, $e->getMessage());
        }
    }
}
