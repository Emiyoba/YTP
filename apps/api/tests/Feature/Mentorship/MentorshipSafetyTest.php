<?php

namespace Tests\Feature\Mentorship;

use App\Models\User;
use App\Modules\Identity\Services\AccountDeletionService;
use App\Modules\Mentorship\Models\MentorAffiliation;
use App\Modules\Mentorship\Models\MentorProfile;
use App\Modules\Mentorship\Models\Mentorship;
use App\Modules\Mentorship\Models\MentorshipAppeal;
use App\Modules\Mentorship\Models\MentorshipBlock;
use App\Modules\Mentorship\Models\MentorshipMaterialShare;
use App\Modules\Mentorship\Models\MentorshipMessage;
use App\Modules\Mentorship\Models\MentorshipModerationAction;
use App\Modules\Mentorship\Models\MentorshipNoticePreference;
use App\Modules\Mentorship\Models\MentorshipProgramme;
use App\Modules\Mentorship\Models\MentorshipProgrammeMentor;
use App\Modules\Mentorship\Models\MentorshipReport;
use App\Modules\Mentorship\Models\MentorshipSafeguardingView;
use App\Modules\Mentorship\Models\MentorTopic;
use App\Modules\Mentorship\Models\OrganisationMemberPermission as Key;
use App\Modules\Mentorship\Models\OrganisationMentorshipProfile;
use App\Modules\Mentorship\Services\Programmes;
use App\Modules\Opportunities\Models\Organisation;
use App\Modules\Opportunities\Models\OrganisationMember;
use App\Modules\Opportunities\Notifications\OpportunityNotice;
use App\Modules\Talent\Models\Language;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Identity\IdentityTestCase;

/** M7.9a "Reports, safeguarding, moderation and appeals" (M7_9_PLAN §4, D-199, T2 to T9, T16). */
class MentorshipSafetyTest extends IdentityTestCase
{
    private const NOW = '2027-03-01 08:00:00';

    private string $topic;

    protected function setUp(): void
    {
        parent::setUp();
        RateLimiter::for('mentorship-writes', fn () => Limit::none());
        RateLimiter::for('organisation-review', fn () => Limit::none());
        $this->travelTo(CarbonImmutable::parse(self::NOW, 'UTC'));
        $this->topic = MentorTopic::active()->value('id');
    }

    /* Helpers ---------------------------------------------------------------------------------- */

    private function declared(User $user): User
    {
        $user->forceFill(['mentorship_adult_declared_at' => now()])->save();

        return $user;
    }

    private function mentor(): User
    {
        $mentor = $this->declared($this->user('mentor', 'youth'));
        $profile = MentorProfile::create(['user_id' => $mentor->id, 'headline' => 'Engineer mentoring graduates', 'bio' => str_repeat('Experienced mentor. ', 3),
            'max_active_mentees' => 5, 'discoverable' => true]);
        $profile->forceFill(['status' => 'published', 'published_at' => now()])->save();
        $profile->topics()->sync([$this->topic]);

        return $mentor;
    }

    private function profileOf(User $mentor): MentorProfile
    {
        return MentorProfile::where('user_id', $mentor->id)->firstOrFail();
    }

    /** @return array{0: User, 1: User, 2: Mentorship} */
    private function pair(): array
    {
        $mentor = $this->mentor();
        $mentee = $this->declared($this->user('youth'));

        return [$mentor, $mentee, Mentorship::create(['mentor_id' => $mentor->id, 'mentee_id' => $mentee->id, 'status' => 'active', 'started_at' => now()])];
    }

    /** @param array<string, mixed> $extra */
    private function report(User $who, string $type, string $id, array $extra = []): TestResponse
    {
        return $this->actingAsFresh($who)->postJson('/api/v1/mentorship/reports', $extra + ['target_type' => $type, 'target_id' => $id, 'reason' => 'harassment',
            'details' => 'They kept asking to meet at a café.']);
    }

    private function officer(): User
    {
        return $this->user('mentorship_safeguarding_officer');
    }

    /** @param array<string, mixed> $data */
    private function act(User $moderator, array $data): TestResponse
    {
        return $this->actingAsFresh($moderator)->postJson('/api/v1/admin/mentorship/moderation/actions', $data + ['reason' => 'Breaks the mentorship rules.']);
    }

    private function send(User $who, Mentorship $m, string $body): TestResponse
    {
        return $this->actingAsFresh($who)->postJson("/api/v1/mentorship/mentorships/{$m->id}/messages", ['body' => $body]);
    }

    /** @return array{0: Organisation, 1: User} */
    private function organisation(): array
    {
        $owner = $this->user('employer');
        $org = Organisation::create(['name' => 'Kabwe Mentors', 'type' => 'ngo', 'contact_email' => 'kabwe-mentors@example.org']);
        DB::table('organisations')->where('id', $org->id)->update(['verification_status' => 'pending']);
        DB::table('organisations')->where('id', $org->id)->update(['verification_status' => 'verified', 'verified_at' => now(),
            'verification_expires_at' => now()->addYear(), 'mentorship_mode' => 'offers']);
        $member = OrganisationMember::create(['organisation_id' => $org->id, 'user_id' => $owner->id, 'role' => 'owner', 'joined_at' => now()]);
        foreach ([Key::PROGRAMME_MANAGER, Key::COORDINATOR] as $key) {
            Key::create(['organisation_member_id' => $member->id, 'permission' => $key, 'granted_by' => $owner->id, 'granted_at' => now()]);
        }
        $profile = OrganisationMentorshipProfile::create(['organisation_id' => $org->id, 'summary' => str_repeat('We mentor young people. ', 3)]);
        $profile->forceFill(['status' => 'published', 'published_at' => now()])->save();
        $profile->topics()->sync([$this->topic]);
        $profile->languages()->sync([Language::firstOrCreate(['slug' => 'english'], ['name' => 'English', 'status' => 'active'])->id]);

        return [$org->refresh(), $owner];
    }

    private function programme(Organisation $org, User $manager): string
    {
        $today = CarbonImmutable::now(Programmes::ZONE);
        $url = "/api/v1/employer/organisations/{$org->id}/mentorship/programmes";
        $id = (string) $this->actingAsFresh($manager)->postJson($url, [
            'title' => 'Graduate engineers programme', 'summary' => 'Six months of mentoring for new engineers.',
            'description' => str_repeat('Each participant is matched with an experienced engineer. ', 2), 'objectives' => null,
            'eligibility' => ['A recent engineering graduate'], 'admission' => 'first_come', 'places' => 20, 'per_mentor_limit' => null,
            'applications_open_on' => $today->toDateString(), 'applications_close_on' => $today->addDays(10)->toDateString(),
            'starts_on' => $today->addDays(14)->toDateString(), 'ends_on' => $today->addMonths(6)->toDateString(), 'topics' => [$this->topic],
        ])->assertCreated()->json('data.id');
        $mentor = $this->mentor();
        MentorAffiliation::create(['organisation_id' => $org->id, 'user_id' => $mentor->id, 'status' => 'active', 'invited_at' => now(), 'expires_at' => now()->addDays(14)]);
        $this->actingAsFresh($manager)->postJson("{$url}/{$id}/mentors", ['user_id' => $mentor->id])->assertCreated();
        $row = MentorshipProgrammeMentor::where('programme_id', $id)->where('user_id', $mentor->id)->where('status', 'invited')->firstOrFail();
        $this->actingAsFresh($mentor)->postJson("/api/v1/mentorship/programme-invitations/{$row->id}/accept")->assertOk();
        $this->actingAsFresh($manager)->postJson("{$url}/{$id}/actions/publish")->assertOk();

        return $id;
    }

    /* Reporting -------------------------------------------------------------------------------- */

    public function test_people_report_only_what_they_can_see_and_never_learn_who_reported_them(): void
    {
        [$mentor, $mentee, $m] = $this->pair();
        $stranger = $this->declared($this->user('youth'));
        $profile = $this->profileOf($mentor);

        // A published profile: anyone signed in. A mentorship: only its two people.
        $this->report($stranger, 'mentor_profile', $profile->id)->assertCreated();
        $this->report($stranger, 'mentorship', $m->id)->assertNotFound();
        $this->report($mentee, 'mentorship', $m->id)->assertCreated();
        // One's own profile is not reportable; neither is a draft profile one has never met.
        $this->report($mentor, 'mentor_profile', $profile->id)->assertNotFound();
        $draft = MentorProfile::create(['user_id' => $this->user('mentor')->id, 'headline' => 'Draft mentor', 'bio' => 'Not yet published.', 'max_active_mentees' => 2]);
        $this->report($stranger, 'mentor_profile', $draft->id)->assertNotFound();

        // A message: the other person only, never one's own.
        $this->send($mentor, $m, 'Hello, welcome to your mentorship.')->assertCreated();
        $msg = (string) MentorshipMessage::where('mentorship_id', $m->id)->latest('sent_at')->value('id');
        $this->report($mentor, 'message', $msg)->assertNotFound();
        $this->report($stranger, 'message', $msg)->assertNotFound();
        $this->report($mentee, 'message', $msg, ['reason' => 'inappropriate'])->assertCreated();
        $row = MentorshipReport::where('target_id', $msg)->firstOrFail();
        $this->assertSame([$mentor->id, $m->id, $mentee->id], [$row->subject_id, $row->mentorship_id, $row->reporter_id]);

        // Duplicates while open, unknown reasons, and the automatic-only reason are refused.
        $this->report($mentee, 'message', $msg)->assertUnprocessable()->assertJsonValidationErrors('report');
        $this->report($mentee, 'mentorship', $m->id, ['reason' => 'repeated_concerns'])->assertUnprocessable()->assertJsonValidationErrors('reason');
        $this->report($mentee, 'mentorship', $m->id, ['details' => str_repeat('x', 2001)])->assertUnprocessable()->assertJsonValidationErrors('details');

        // The reported mentor sees nothing about the reports, and the audit never carries their details.
        $this->actingAsFresh($mentor)->getJson('/api/v1/mentorship/moderation')->assertOk()->assertJsonCount(0, 'data');
        $this->assertDatabaseMissing('audit_logs', ['action' => 'mentorship.report.created', 'metadata->details' => 'They kept asking to meet at a café.']);

        // At most 10 a day per person.
        for ($i = 0; $i < 7; $i++) {
            $p = $this->profileOf($this->mentor());
            $this->report($stranger, 'mentor_profile', $p->id)->assertCreated();
        }
        $this->report($stranger, 'mentor_profile', $this->profileOf($this->mentor())->id)->assertCreated(); // the 9th
        $this->report($stranger, 'mentor_profile', $this->profileOf($this->mentor())->id)->assertCreated(); // the 10th
        $this->report($stranger, 'mentor_profile', $this->profileOf($this->mentor())->id)->assertUnprocessable()->assertJsonValidationErrors('report');
    }

    public function test_reporting_can_also_block_the_person_which_ends_the_mentorship(): void
    {
        [$mentor, $mentee, $m] = $this->pair();
        $this->report($mentee, 'mentorship', $m->id, ['also_block' => true])->assertCreated()->assertJsonPath('data.blocked', true);
        $this->assertTrue(MentorshipBlock::where('blocker_id', $mentee->id)->where('blocked_id', $mentor->id)->exists());
        $this->assertSame('cancelled', $m->fresh()->status);
        $this->assertSame('blocked', $m->fresh()->end_reason);
    }

    /* Safeguarding ----------------------------------------------------------------------------- */

    public function test_only_safeguarding_officers_read_a_reported_mentorship_while_the_report_is_open_and_each_view_is_recorded(): void
    {
        [$mentor, $mentee, $m] = $this->pair();
        $this->send($mentor, $m, 'Can we meet at the mall on Saturday?')->assertCreated();
        $this->send($mentor, $m, 'Send me your home address')->assertCreated();
        $withdrawn = (string) MentorshipMessage::where('mentorship_id', $m->id)->where('body', 'Send me your home address')->value('id');
        $this->actingAsFresh($mentor)->postJson("/api/v1/mentorship/messages/{$withdrawn}/withdraw")->assertOk();
        $secret = 'PRIVATE-NOTE-NEVER-SHOWN';
        $this->actingAsFresh($mentor)->postJson('/api/v1/mentorship/private-notes', ['mentorship_id' => $m->id, 'body' => $secret])->assertCreated();
        $report = (string) $this->report($mentee, 'mentorship', $m->id)->assertCreated()->json('data.id');

        $base = '/api/v1/admin/mentorship/safeguarding/reports';
        // Not for young people, ordinary staff, or the reported people.
        $this->actingAsFresh($mentee)->getJson($base)->assertForbidden();
        $this->actingAsFresh($this->user('iaz_staff'))->getJson($base)->assertForbidden();

        // A moderator (YTP Administrator) sees the queue and the report with the reporter, but no sections.
        $admin = $this->user('iaz_admin');
        $this->actingAsFresh($admin)->getJson($base)->assertOk()->assertJsonPath('data.0.id', $report)->assertJsonPath('data.0.reporter', $mentee->full_name);
        $this->actingAsFresh($admin)->getJson("{$base}/{$report}")->assertOk()->assertJsonPath('data.sections', [])->assertJsonMissingPath('data.views');
        $this->actingAsFresh($admin)->getJson("{$base}/{$report}/sections/messages")->assertNotFound();
        $this->assertSame(0, MentorshipSafeguardingView::count());

        // A safeguarding officer opens each section; each opening is recorded and audited.
        $officer = $this->officer();
        $this->actingAsFresh($officer)->getJson("{$base}/{$report}")->assertOk()->assertJsonPath('data.sections', MentorshipSafeguardingView::SECTIONS);
        $messages = $this->actingAsFresh($officer)->getJson("{$base}/{$report}/sections/messages")->assertOk();
        $messages->assertJsonPath('data.0.body', 'Can we meet at the mall on Saturday?')->assertJsonPath('data.1.body', 'Send me your home address');
        $this->assertNotNull($messages->json('data.1.withdrawn_at'));
        foreach (MentorshipSafeguardingView::SECTIONS as $section) {
            $body = $this->actingAsFresh($officer)->getJson("{$base}/{$report}/sections/{$section}")->assertOk()->getContent();
            $this->assertStringNotContainsString($secret, $body, "The {$section} section must never show a private note (H30).");
        }
        $this->assertSame(1 + count(MentorshipSafeguardingView::SECTIONS), MentorshipSafeguardingView::where('report_id', $report)->where('viewer_id', $officer->id)->count());
        $this->assertDatabaseHas('audit_logs', ['action' => 'mentorship.safeguarding.section_viewed', 'actor_id' => $officer->id]);
        $this->actingAsFresh($officer)->getJson("{$base}/{$report}/sections/private_notes")->assertNotFound();
        $this->actingAsFresh($officer)->getJson("{$base}/{$report}")->assertOk()->assertJsonCount(1 + count(MentorshipSafeguardingView::SECTIONS), 'data.views');

        // Once the report is closed, access ends.
        $this->actingAsFresh($admin)->postJson("/api/v1/admin/mentorship/moderation/reports/{$report}/dismiss")->assertOk();
        $this->actingAsFresh($officer)->getJson("{$base}/{$report}/sections/messages")->assertNotFound();
        $this->actingAsFresh($admin)->postJson("/api/v1/admin/mentorship/moderation/reports/{$report}/dismiss")->assertStatus(409);
        $this->actingAsFresh($officer)->getJson("{$base}?status=dismissed")->assertOk()->assertJsonPath('data.0.id', $report);

        // The access records and reports are kept.
        $this->expectException(QueryException::class);
        DB::transaction(fn () => MentorshipSafeguardingView::where('report_id', $report)->delete());
    }

    public function test_reports_and_moderation_actions_are_kept_by_the_database(): void
    {
        [$mentor, $mentee, $m] = $this->pair();
        $report = (string) $this->report($mentee, 'mentorship', $m->id)->assertCreated()->json('data.id');
        $action = (string) $this->act($this->user('iaz_admin'), ['action' => 'warn_person', 'target_id' => $mentor->id, 'report_id' => $report])->assertCreated()->json('data.id');
        try {
            DB::transaction(fn () => MentorshipReport::whereKey($report)->delete());
            $this->fail('A report was deleted.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('Mentorship reports are kept', $e->getMessage());
        }
        try {
            DB::transaction(fn () => DB::table('mentorship_moderation_actions')->where('id', $action)->update(['reason' => 'Changed']));
            $this->fail('An action was changed.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('cannot be changed', $e->getMessage());
        }
        $this->assertSame('actioned', MentorshipReport::find($report)->status);
    }

    /* Moderation ------------------------------------------------------------------------------- */

    public function test_hiding_a_profile_removes_it_from_discovery_and_the_mentor_can_appeal_to_a_different_moderator(): void
    {
        Notification::fake();
        $mentor = $this->mentor();
        $profile = $this->profileOf($mentor);
        $mentee = $this->declared($this->user('youth'));
        // The mentor turned off "work" emails; moderation is emailed anyway (T7).
        MentorshipNoticePreference::create(['user_id' => $mentor->id, 'notice_group' => 'work', 'email' => false]);
        $report = (string) $this->report($mentee, 'mentor_profile', $profile->id)->assertCreated()->json('data.id');

        $first = $this->user('iaz_admin');
        $this->act($mentee, ['action' => 'hide_profile', 'target_id' => $profile->id])->assertForbidden();
        $action = (string) $this->act($first, ['action' => 'hide_profile', 'target_id' => $profile->id, 'report_id' => $report])->assertCreated()->json('data.id');
        $this->assertSame('hidden', $profile->fresh()->status);
        $this->assertSame('actioned', MentorshipReport::find($report)->status);
        $this->act($first, ['action' => 'hide_profile', 'target_id' => $profile->id])->assertStatus(409);
        $ids = collect($this->actingAsFresh($mentee)->getJson('/api/v1/mentorship/mentors')->assertOk()->json('data'))->pluck('id');
        $this->assertNotContains($profile->id, $ids);
        Notification::assertSentTo($mentor, OpportunityNotice::class, fn (OpportunityNotice $n, array $channels) => $n->kind === 'mentorship_moderation'
            && in_array('mail', $channels, true) && in_array('Reason: Breaks the mentorship rules.', $n->lines, true));

        // The mentor sees the notice and appeals once; someone else cannot.
        $this->actingAsFresh($mentor)->getJson('/api/v1/mentorship/moderation')->assertOk()
            ->assertJsonPath('data.0.id', $action)->assertJsonPath('data.0.can_appeal', true)->assertJsonPath('data.0.reason', 'Breaks the mentorship rules.');
        $this->actingAsFresh($mentee)->postJson("/api/v1/mentorship/moderation/{$action}/appeal", ['message' => 'Not me'])->assertNotFound();
        $appeal = (string) $this->actingAsFresh($mentor)->postJson("/api/v1/mentorship/moderation/{$action}/appeal", ['message' => 'I never met anyone in person.'])
            ->assertCreated()->json('data.id');
        $this->actingAsFresh($mentor)->postJson("/api/v1/mentorship/moderation/{$action}/appeal", ['message' => 'Again'])->assertStatus(409);

        // The moderator who acted cannot decide it; another one can.
        $decide = "/api/v1/admin/mentorship/moderation/appeals/{$appeal}/decide";
        $this->actingAsFresh($first)->postJson($decide, ['decision' => 'overturned', 'reason' => 'Fine'])->assertForbidden();
        $second = $this->user('super_admin');
        $this->actingAsFresh($second)->getJson('/api/v1/admin/mentorship/moderation')->assertOk()->assertJsonPath('data.appeals.0.id', $appeal)->assertJsonPath('data.appeals.0.can_decide', true);
        $this->actingAsFresh($second)->postJson($decide, ['decision' => 'overturned', 'reason' => 'The report was not substantiated.'])->assertOk()->assertJsonPath('data.status', 'overturned');
        $this->assertSame('paused', $profile->fresh()->status);
        $this->assertTrue(MentorshipModerationAction::where('reverses_id', $action)->where('action', 'restore_profile')->exists());
        $this->actingAsFresh($second)->postJson($decide, ['decision' => 'upheld', 'reason' => 'Again'])->assertStatus(409);
        $hidden = collect($this->actingAsFresh($mentor)->getJson('/api/v1/mentorship/moderation')->assertOk()->json('data'))->firstWhere('id', $action);
        $this->assertSame([true, 'overturned', false], [$hidden['reversed'], $hidden['appeal']['status'], $hidden['can_appeal']]);
        Notification::assertSentTo($mentor, OpportunityNotice::class, fn (OpportunityNotice $n) => $n->kind === 'mentorship_appeal_decided');

        // A warning restricts nothing and cannot be appealed.
        $warning = (string) $this->act($second, ['action' => 'warn_person', 'target_id' => $mentor->id])->assertCreated()->json('data.id');
        $this->actingAsFresh($mentor)->postJson("/api/v1/mentorship/moderation/{$warning}/appeal", ['message' => 'Why?'])->assertStatus(409);
    }

    public function test_a_suspended_mentorship_is_read_only_and_can_be_reinstated_or_ended(): void
    {
        Notification::fake();
        [$mentor, $mentee, $m] = $this->pair();
        $moderator = $this->user('iaz_admin');
        $this->act($moderator, ['action' => 'reinstate_mentorship', 'target_id' => $m->id])->assertStatus(409);
        $this->act($moderator, ['action' => 'suspend_mentorship', 'target_id' => $m->id])->assertCreated();
        $this->assertSame('suspended', $m->fresh()->status);
        $this->send($mentor, $m, 'Still there?')->assertStatus(422);
        // Both people can still read the mentorship's messages.
        $this->actingAsFresh($mentee)->getJson("/api/v1/mentorship/mentorships/{$m->id}/messages")->assertOk();
        Notification::assertSentTo([$mentor, $mentee], OpportunityNotice::class, fn (OpportunityNotice $n) => $n->kind === 'mentorship_moderation');

        $this->act($moderator, ['action' => 'reinstate_mentorship', 'target_id' => $m->id])->assertCreated();
        $this->assertSame('active', $m->fresh()->status);
        $this->send($mentor, $m, 'Welcome back')->assertCreated();

        $this->act($moderator, ['action' => 'end_mentorship', 'target_id' => $m->id])->assertCreated();
        $this->assertSame(['terminated', 'moderation'], [$m->fresh()->status, $m->fresh()->end_reason]);
        $this->act($moderator, ['action' => 'end_mentorship', 'target_id' => $m->id])->assertStatus(409);
        $action = MentorshipModerationAction::where('action', 'end_mentorship')->firstOrFail();
        $this->assertSame($mentor->id, $action->subject_id);
    }

    public function test_a_hidden_material_opens_only_for_its_owner_and_cannot_be_shared(): void
    {
        [$mentor, $mentee, $m] = $this->pair();
        $material = (string) $this->actingAsFresh($mentor)->postJson('/api/v1/mentorship/library', [
            'kind' => 'link', 'title' => 'Interview practice video', 'usage' => 'open_licence', 'licence' => 'CC BY 4.0', 'url' => 'https://videos.example.org/interviews',
        ])->assertCreated()->json('data.id');
        $this->actingAsFresh($mentor)->postJson("/api/v1/mentorship/library/{$material}/shares", ['mentorship_ids' => [$m->id]])->assertOk();
        $share = (string) MentorshipMaterialShare::where('material_id', $material)->value('id');
        $this->actingAsFresh($mentee)->postJson("/api/v1/mentorship/material-shares/{$share}/download")->assertOk();
        $this->report($mentee, 'material', $material, ['reason' => 'copyright'])->assertCreated();
        $this->report($this->declared($this->user('youth')), 'material', $material)->assertNotFound();

        $this->act($this->user('iaz_admin'), ['action' => 'hide_material', 'target_id' => $material])->assertCreated();
        $this->actingAsFresh($mentee)->postJson("/api/v1/mentorship/material-shares/{$share}/download")->assertNotFound();
        $this->actingAsFresh($mentor)->postJson("/api/v1/mentorship/library/{$material}/download")->assertOk();
        $this->actingAsFresh($mentor)->getJson('/api/v1/mentorship/library')->assertOk()
            ->assertJsonPath('data.0.hidden', true)->assertJsonPath('data.0.hidden_reason', 'Breaks the mentorship rules.');
        $other = Mentorship::create(['mentor_id' => $mentor->id, 'mentee_id' => $this->declared($this->user('youth'))->id, 'status' => 'active', 'started_at' => now()]);
        $this->actingAsFresh($mentor)->postJson("/api/v1/mentorship/library/{$material}/shares", ['mentorship_ids' => [$other->id]])
            ->assertUnprocessable()->assertJsonValidationErrors('material');
        $this->assertSame(0, MentorshipReport::where('target_id', $material)->where('status', 'open')->count());
    }

    public function test_a_hidden_programme_is_not_listed_and_takes_no_applications_and_its_managers_can_appeal(): void
    {
        Notification::fake();
        [$org, $manager] = $this->organisation();
        $id = $this->programme($org, $manager);
        $youth = $this->declared($this->user('youth'));
        $this->actingAsFresh($youth)->getJson('/api/v1/mentorship/programmes')->assertOk()->assertJsonPath('data.0.id', $id);
        $this->report($youth, 'programme', $id, ['reason' => 'spam'])->assertCreated();

        $action = (string) $this->act($this->user('iaz_admin'), ['action' => 'hide_programme', 'target_id' => $id])->assertCreated()->json('data.id');
        $this->assertNotNull(MentorshipProgramme::find($id)->moderation_hidden_at);
        $this->actingAsFresh($youth)->getJson('/api/v1/mentorship/programmes')->assertOk()->assertJsonCount(0, 'data');
        $this->actingAsFresh($youth)->postJson("/api/v1/mentorship/programmes/{$id}/applications", [
            'statement' => 'I graduated last year and want help finding my first job.', 'eligibility_confirmed' => true,
        ])->assertNotFound();
        Notification::assertSentTo($manager, OpportunityNotice::class, fn (OpportunityNotice $n) => $n->kind === 'mentorship_moderation');

        // A member of the organisation cannot decide the appeal even with the permission.
        $this->actingAsFresh($manager)->postJson("/api/v1/mentorship/moderation/{$action}/appeal", ['message' => 'Our programme is genuine.'])->assertCreated();
        $appeal = MentorshipAppeal::where('action_id', $action)->firstOrFail();
        $insider = $this->user('super_admin');
        OrganisationMember::create(['organisation_id' => $org->id, 'user_id' => $insider->id, 'role' => 'recruiter', 'joined_at' => now()]);
        $this->actingAsFresh($insider)->postJson("/api/v1/admin/mentorship/moderation/appeals/{$appeal->id}/decide", ['decision' => 'overturned', 'reason' => 'Fine'])->assertForbidden();
        $this->actingAsFresh($this->user('super_admin'))->postJson("/api/v1/admin/mentorship/moderation/appeals/{$appeal->id}/decide", ['decision' => 'upheld', 'reason' => 'It asked applicants for fees.'])
            ->assertOk();
        $this->assertNotNull(MentorshipProgramme::find($id)->moderation_hidden_at);
    }

    /* Roles, the download and deletion --------------------------------------------------------- */

    public function test_the_roles_hold_the_new_permissions_as_planned(): void
    {
        $this->assertTrue($this->officer()->hasPermission('mentorship.safeguarding'));
        $this->assertTrue($this->officer()->hasPermission('mentorship.moderate'));
        $admin = $this->user('iaz_admin');
        $this->assertTrue($admin->hasPermission('mentorship.moderate'));
        $this->assertFalse($admin->hasPermission('mentorship.safeguarding'));
        $this->assertFalse($this->user('super_admin')->hasPermission('mentorship.safeguarding'));
        $this->assertFalse($this->user('iaz_staff')->hasPermission('mentorship.moderate'));
    }

    public function test_the_download_has_reports_made_and_moderation_about_me_and_deletion_keeps_the_records(): void
    {
        [$mentor, $mentee, $m] = $this->pair();
        $this->report($mentee, 'mentorship', $m->id)->assertCreated();
        $this->act($this->user('iaz_admin'), ['action' => 'warn_person', 'target_id' => $mentor->id])->assertCreated();

        $this->actingAsFresh($mentee)->getJson('/api/v1/me/data-export')->assertOk()
            ->assertJsonPath('mentorship.reports_made.0.reason', 'harassment')->assertJsonPath('mentorship.reports_made.0.status', 'open')
            ->assertJsonCount(0, 'mentorship.moderation_about_me');
        $this->actingAsFresh($mentor)->getJson('/api/v1/me/data-export')->assertOk()
            ->assertJsonCount(0, 'mentorship.reports_made')->assertJsonPath('mentorship.moderation_about_me.0.action', 'warn_person');

        app(AccountDeletionService::class)->delete($mentee->fresh());
        app(AccountDeletionService::class)->delete($mentor->fresh());
        $report = MentorshipReport::firstOrFail();
        $this->assertNull($report->reporter_id);
        $this->assertNull(MentorshipModerationAction::firstOrFail()->subject_id);
    }
}
