<?php

namespace Tests\Feature\Mentorship;

use App\Models\User;
use App\Modules\Identity\Services\AccountDeletionService;
use App\Modules\Mentorship\Models\MentorProfile;
use App\Modules\Mentorship\Models\Mentorship;
use App\Modules\Mentorship\Models\MentorshipActionItem;
use App\Modules\Mentorship\Models\MentorshipAgreement;
use App\Modules\Mentorship\Models\MentorshipGoal;
use App\Modules\Mentorship\Models\MentorshipMilestone;
use App\Modules\Mentorship\Models\MentorshipNoticeFailure;
use App\Modules\Mentorship\Models\MentorshipProgramme;
use App\Modules\Mentorship\Models\MentorshipProgrammeApplication;
use App\Modules\Mentorship\Models\MentorshipSession;
use App\Modules\Mentorship\Models\MentorshipSessionParticipant;
use App\Modules\Mentorship\Notifications\MentorshipNotice;
use App\Modules\Mentorship\Services\Reminders;
use App\Modules\Opportunities\Models\Organisation;
use App\Modules\Opportunities\Notifications\OpportunityNotice;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Queue\Job;
use Illuminate\Database\QueryException;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Mockery;
use RuntimeException;
use Tests\Feature\Identity\IdentityTestCase;

/** M7.8a "Notices, reminders and preferences" (M7_8_PLAN §4.1 to §4.5, D-189, Q2 to Q6, Q14). */
class MentorshipNoticesTest extends IdentityTestCase
{
    private const NOW = '2027-02-01 06:00:00';

    protected function setUp(): void
    {
        parent::setUp();
        RateLimiter::for('mentorship-writes', fn () => Limit::none());
        $this->travelTo(CarbonImmutable::parse(self::NOW, 'UTC'));
    }

    /** An active mentorship between a new mentor and a new mentee. @return array{0: User, 1: User, 2: Mentorship} */
    private function pair(): array
    {
        $mentor = $this->user('mentor', 'youth');
        $mentor->forceFill(['mentorship_adult_declared_at' => now()])->save();
        $profile = MentorProfile::create(['user_id' => $mentor->id, 'headline' => 'Engineer mentoring graduates', 'bio' => str_repeat('Experienced mentor. ', 3),
            'max_active_mentees' => 5, 'discoverable' => true]);
        $profile->forceFill(['status' => 'published', 'published_at' => now()])->save();
        $mentee = $this->user('youth');
        $mentee->forceFill(['mentorship_adult_declared_at' => now()])->save();

        return [$mentor, $mentee, Mentorship::create(['mentor_id' => $mentor->id, 'mentee_id' => $mentee->id, 'status' => 'active', 'started_at' => now()])];
    }

    /** An accepted agreement with one goal. */
    private function goal(User $mentor, User $mentee, Mentorship $m): MentorshipGoal
    {
        $this->actingAsFresh($mentor)->postJson("/api/v1/mentorship/mentorships/{$m->id}/agreements", [
            'frequency' => 'fortnightly', 'expected_months' => 3, 'communication' => 'Messages in YTP between sessions.',
            'ground_rules' => MentorshipAgreement::DEFAULT_GROUND_RULES, 'goals' => [['title' => 'Find a first engineering job']],
        ])->assertCreated();
        $this->actingAsFresh($mentee)->postJson('/api/v1/mentorship/agreements/'.MentorshipAgreement::where('mentorship_id', $m->id)->value('id').'/accept')->assertOk();

        return MentorshipGoal::where('mentorship_id', $m->id)->firstOrFail();
    }

    /** @return list<string> the kinds of the person's mentorship list entries */
    private function kinds(User $user): array
    {
        return $user->fresh()->notifications()->where('data->workspace', 'mentorship')->get()->pluck('data.kind')->sort()->values()->all();
    }

    /* The list and email preferences (Q2, Q3) --------------------------------------------------- */

    public function test_mentorship_notices_are_listed_and_emailed_unless_the_group_is_turned_off(): void
    {
        Notification::fake();
        [, $mentee] = $this->pair();
        $notice = fn (string $kind) => MentorshipNotice::make($kind, 'Subject', ['Line'], '/app/mentorship');

        $mentee->notify($notice('mentorship_agreement_proposed'));
        Notification::assertSentTo($mentee, OpportunityNotice::class, fn ($n, array $channels) => $n->kind === 'mentorship_agreement_proposed' && $channels === ['mail', 'database']);

        $this->actingAsFresh($mentee)->getJson('/api/v1/mentorship/notice-preferences')->assertOk()
            ->assertJsonCount(6, 'data.groups')->assertJsonPath('data.groups.2.group', 'work')->assertJsonPath('data.groups.2.email', true);
        $this->actingAsFresh($mentee)->putJson('/api/v1/mentorship/notice-preferences', ['email' => ['work' => 'maybe']])->assertJsonValidationErrors('email.work');
        $this->actingAsFresh($mentee)->putJson('/api/v1/mentorship/notice-preferences', ['email' => ['work' => false, 'sessions' => false, 'nonsense' => false]])->assertOk()
            ->assertJsonPath('data.groups.2.email', false)->assertJsonPath('data.groups.1.email', false)->assertJsonPath('data.groups.0.email', true);

        Notification::fake();
        $mentee->fresh()->notify($notice('mentorship_milestone_achieved'));
        $mentee->fresh()->notify($notice('mentorship_session_cancelled'));
        $mentee->fresh()->notify($notice('mentorship_session_reminder'));
        $mentee->fresh()->notify($notice('mentorship_material_shared'));
        Notification::assertSentTo($mentee, OpportunityNotice::class, fn ($n, array $channels) => $n->kind === 'mentorship_milestone_achieved' && $channels === ['database']);
        Notification::assertSentTo($mentee, OpportunityNotice::class, fn ($n, array $channels) => $n->kind === 'mentorship_session_cancelled' && $channels === ['database']);
        // Session reminders are always emailed (Q3); other groups keep email.
        Notification::assertSentTo($mentee, OpportunityNotice::class, fn ($n, array $channels) => $n->kind === 'mentorship_session_reminder' && $channels === ['mail', 'database']);
        Notification::assertSentTo($mentee, OpportunityNotice::class, fn ($n, array $channels) => $n->kind === 'mentorship_material_shared' && $channels === ['mail', 'database']);

        $this->actingAsFresh($mentee)->getJson('/api/v1/me/data-export')->assertOk()->assertJsonCount(2, 'mentorship.notice_preferences')
            ->assertJsonPath('mentorship.notice_preferences.0.email', false);
    }

    public function test_the_mentorship_list_and_unread_count(): void
    {
        [$mentor, $mentee, $m] = $this->pair();
        $this->goal($mentor, $mentee, $m);
        // The agreement emails now also reach each person's mentorship list.
        $this->assertSame(['mentorship_agreement_proposed'], $this->kinds($mentee));
        $this->assertSame(['mentorship_agreement_accepted'], $this->kinds($mentor));
        $this->actingAsFresh($mentee)->getJson('/api/v1/me/notifications/unread')->assertOk()->assertJsonPath('data.mentorship', 1);
        $list = $this->actingAsFresh($mentee)->getJson('/api/v1/me/notifications?workspace=mentorship')->assertOk()
            ->assertJsonPath('data.0.kind', 'mentorship_agreement_proposed')->assertJsonPath('data.0.link', "/app/mentorship/m/{$m->id}");
        $this->actingAsFresh($mentee)->postJson('/api/v1/me/notifications/'.$list->json('data.0.id').'/read')->assertOk();
        $this->actingAsFresh($mentee)->getJson('/api/v1/me/notifications/unread')->assertJsonPath('data.mentorship', 0);
        $this->actingAsFresh($mentor)->getJson('/api/v1/me/notifications?workspace=nonsense')->assertJsonValidationErrors('workspace');
    }

    /* Reminders (Q4) ---------------------------------------------------------------------------- */

    public function test_the_morning_round_sends_each_reminder_once_and_only_for_active_mentorships(): void
    {
        [$mentor, $mentee, $m] = $this->pair();
        $goal = $this->goal($mentor, $mentee, $m);
        $today = CarbonImmutable::now(Reminders::ZONE)->startOfDay();
        MentorshipActionItem::create(['mentorship_id' => $m->id, 'owner' => 'mentee', 'title' => 'Update the CV', 'due_on' => $today->addDay(), 'created_by' => $mentor->id]);
        MentorshipActionItem::create(['mentorship_id' => $m->id, 'owner' => 'mentor', 'title' => 'Send the job list', 'due_on' => $today->subDays(2), 'created_by' => $mentor->id]);
        MentorshipActionItem::create(['mentorship_id' => $m->id, 'owner' => 'mentee', 'title' => 'Far away', 'due_on' => $today->addDays(10), 'created_by' => $mentor->id]);
        $soon = MentorshipMilestone::create(['mentorship_id' => $m->id, 'goal_id' => $goal->id, 'title' => 'Five applications', 'status' => 'planned',
            'due_on' => $today->addDays(Reminders::MILESTONE_SOON_DAYS), 'created_by' => $mentor->id]);
        $waiting = MentorshipMilestone::create(['mentorship_id' => $m->id, 'goal_id' => $goal->id, 'title' => 'Mock interview', 'status' => 'planned', 'created_by' => $mentor->id]);
        $waiting->forceFill(['status' => 'marked_done', 'marked_done_by' => $mentor->id, 'marked_done_at' => now()->subDays(8)])->save();
        $this->assertNotNull($soon->id);

        // Another pair: an agreement proposal waiting 6 days; a paused mentorship gets nothing.
        [$mentor2, $mentee2, $m2] = $this->pair();
        $this->actingAsFresh($mentor2)->postJson("/api/v1/mentorship/mentorships/{$m2->id}/agreements", [
            'frequency' => 'monthly', 'expected_months' => 3, 'communication' => 'Messages in YTP.', 'ground_rules' => MentorshipAgreement::DEFAULT_GROUND_RULES,
            'goals' => [['title' => 'Plan a career change']],
        ])->assertCreated();
        MentorshipAgreement::where('mentorship_id', $m2->id)->update(['created_at' => now()->subDays(6)]);
        [$mentor3, , $m3] = $this->pair();
        MentorshipActionItem::create(['mentorship_id' => $m3->id, 'owner' => 'mentor', 'title' => 'Paused item', 'due_on' => $today->addDay(), 'created_by' => $mentor3->id]);
        $m3->forceFill(['status' => 'paused'])->save();

        // A programme place offered 5 days ago (2 days left to confirm).
        $org = Organisation::create(['name' => 'Reminder Org', 'type' => 'ngo', 'contact_email' => 'reminders@example.org']);
        $programme = MentorshipProgramme::create(['organisation_id' => $org->id, 'title' => 'Graduates', 'summary' => 'Six months.', 'description' => 'Mentoring for graduates.',
            'eligibility' => [], 'admission' => 'reviewed', 'places' => 5, 'applications_open_on' => $today, 'applications_close_on' => $today->addDays(5),
            'starts_on' => $today->addDays(10), 'ends_on' => $today->addMonths(3), 'status' => 'applications_open']);
        $applicant = $this->user('youth');
        $application = MentorshipProgrammeApplication::create(['programme_id' => $programme->id, 'applicant_id' => $applicant->id, 'statement' => 'I would like a place.',
            'eligibility_confirmed' => true, 'status' => 'submitted']);
        $application->forceFill(['status' => 'accepted', 'decided_at' => now()->subDays(5), 'confirm_by' => now()->addDays(2)])->save();

        $this->assertSame(7, app(Reminders::class)->run());
        $this->assertSame(['mentorship_action_due', 'mentorship_agreement_proposed', 'mentorship_milestone_confirm_reminder', 'mentorship_milestone_due'], $this->kinds($mentee));
        $this->assertSame(['mentorship_action_overdue', 'mentorship_agreement_accepted', 'mentorship_milestone_due'], $this->kinds($mentor));
        $this->assertContains('mentorship_agreement_waiting', $this->kinds($mentee2));
        $this->assertNotContains('mentorship_agreement_waiting', $this->kinds($mentor2));
        $this->assertSame(['programme_place_waiting'], $this->kinds($applicant));
        $this->assertSame([], $this->kinds($mentor3));

        // Once each: the next morning sends nothing new for the same items.
        $this->travel(1)->days();
        $this->assertSame(0, app(Reminders::class)->run());
    }

    /* Failed emails (Q6) ------------------------------------------------------------------------ */

    public function test_a_failed_mentorship_email_is_recorded_and_shown_on_the_session_page(): void
    {
        [$mentor, $mentee, $m] = $this->pair();
        $session = MentorshipSession::create(['mentorship_id' => $m->id, 'kind' => 'one_to_one', 'organiser_id' => $mentor->id, 'title' => 'First session',
            'starts_at' => now()->addDay(), 'duration_minutes' => 60, 'ends_at' => now()->addDay()->addHour(), 'status' => 'scheduled', 'booked' => false, 'proposed_by' => $mentor->id]);
        foreach ([[$mentor, 'organiser'], [$mentee, 'participant']] as [$user, $role]) {
            MentorshipSessionParticipant::create(['session_id' => $session->id, 'user_id' => $user->id, 'role' => $role, 'response' => 'accepted']);
        }
        $fail = function (OpportunityNotice $notice, User $user, array $channels = ['mail']) {
            $job = Mockery::mock(Job::class);
            $job->shouldReceive('payload')->andReturn(['data' => ['command' => serialize(new SendQueuedNotifications(collect([$user]), $notice, $channels))]]);
            event(new JobFailed('redis', $job, new RuntimeException('SMTP refused')));
        };

        $this->actingAsFresh($mentee)->getJson("/api/v1/mentorship/sessions/{$session->id}")->assertOk()->assertJsonPath('data.reminder_failed', false);
        $fail(MentorshipNotice::make('mentorship_session_reminder', 'Tomorrow', ['Line'], '/app', extra: ['session_id' => $session->id]), $mentee);
        // Not recorded: the list entry that failed, and notices outside the mentorship workspace.
        $fail(MentorshipNotice::make('mentorship_session_reminder', 'Tomorrow', ['Line'], '/app', extra: ['session_id' => $session->id]), $mentor, ['database']);
        $fail(new OpportunityNotice('application_received', 'talent', 'Subject', ['Line'], '/app'), $mentor);

        $failure = MentorshipNoticeFailure::sole();
        $this->assertSame([$mentee->id, 'mentorship_session_reminder', $session->id, 'RuntimeException'], [$failure->user_id, $failure->kind, $failure->subject_id, $failure->error]);
        $this->actingAsFresh($mentee)->getJson("/api/v1/mentorship/sessions/{$session->id}")->assertJsonPath('data.reminder_failed', true);
        $this->actingAsFresh($mentor)->getJson("/api/v1/mentorship/sessions/{$session->id}")->assertJsonPath('data.reminder_failed', false);

        // Kept 180 days; removed by the morning round after that; and with the account.
        $failure->forceFill(['failed_at' => now()->subDays(MentorshipNoticeFailure::KEEP_DAYS + 1)])->save();
        app(Reminders::class)->run();
        $this->assertSame(0, MentorshipNoticeFailure::count());
    }

    /* Database guards ----------------------------------------------------------------------------- */

    public function test_database_guards(): void
    {
        $user = $this->user('youth');
        DB::table('mentorship_notice_preferences')->insert(['id' => (string) Str::uuid(), 'user_id' => $user->id, 'notice_group' => 'work', 'email' => false, 'updated_at' => now()]);
        foreach ([
            fn () => DB::table('mentorship_notice_preferences')->insert(['id' => (string) Str::uuid(), 'user_id' => $user->id, 'notice_group' => 'work', 'email' => true, 'updated_at' => now()]),
            fn () => DB::table('mentorship_notice_preferences')->insert(['id' => (string) Str::uuid(), 'user_id' => $user->id, 'notice_group' => 'gossip', 'email' => true, 'updated_at' => now()]),
        ] as $statement) {
            try {
                DB::transaction($statement);
                $this->fail('The database allowed it');
            } catch (QueryException) {
                $this->assertTrue(true);
            }
        }
        MentorshipNoticeFailure::create(['user_id' => $user->id, 'kind' => 'mentorship_session_reminder', 'error' => 'RuntimeException', 'failed_at' => now()]);
        app(AccountDeletionService::class)->delete($user);
        $this->assertSame(0, DB::table('mentorship_notice_preferences')->count() + MentorshipNoticeFailure::count());
    }
}
