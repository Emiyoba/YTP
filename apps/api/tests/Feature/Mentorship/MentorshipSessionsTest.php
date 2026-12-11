<?php

namespace Tests\Feature\Mentorship;

use App\Models\User;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Identity\Services\AccountDeletionService;
use App\Modules\Mentorship\Models\MeetingProvider;
use App\Modules\Mentorship\Models\MentorAvailabilityRule;
use App\Modules\Mentorship\Models\MentorProfile;
use App\Modules\Mentorship\Models\Mentorship;
use App\Modules\Mentorship\Models\MentorshipAgreement;
use App\Modules\Mentorship\Models\MentorshipGoal;
use App\Modules\Mentorship\Models\MentorshipMilestone;
use App\Modules\Mentorship\Models\MentorshipSession;
use App\Modules\Mentorship\Models\MentorshipSessionParticipant;
use App\Modules\Opportunities\Notifications\OpportunityNotice;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Identity\IdentityTestCase;

/** M7.5a (M7_5_PLAN, D-161): pause, agreement, goals and milestones, free times, online sessions, the link and the calendar file. */
class MentorshipSessionsTest extends IdentityTestCase
{
    private const NOW = '2027-01-04 06:00:00';

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        RateLimiter::for('mentorship-writes', fn () => Limit::none());
        $this->travelTo(CarbonImmutable::parse(self::NOW, 'UTC'));
    }

    /* Helpers ---------------------------------------------------------------------------------- */

    /** An active mentorship between a new mentor and a new mentee. @return array{0: User, 1: User, 2: Mentorship} */
    private function pair(): array
    {
        $mentor = $this->user('mentor', 'youth');
        $mentor->forceFill(['mentorship_adult_declared_at' => now()])->save();
        $profile = MentorProfile::create(['user_id' => $mentor->id, 'headline' => 'Engineer mentoring graduates', 'bio' => str_repeat('Experienced mentor. ', 3),
            'max_active_mentees' => 3, 'discoverable' => true]);
        $profile->forceFill(['status' => 'published', 'published_at' => now()])->save();
        $mentee = $this->user('youth');
        $mentee->forceFill(['mentorship_adult_declared_at' => now()])->save();
        $mentorship = Mentorship::create(['mentor_id' => $mentor->id, 'mentee_id' => $mentee->id, 'status' => 'active', 'started_at' => now()]);

        return [$mentor, $mentee, $mentorship];
    }

    private function url(Mentorship $m, string $path = ''): string
    {
        return "/api/v1/mentorship/mentorships/{$m->id}{$path}";
    }

    /** @param list<array<string, mixed>> $goals @param array<string, mixed> $extra */
    private function propose(User $user, Mentorship $m, array $goals, array $extra = []): TestResponse
    {
        return $this->actingAsFresh($user)->postJson($this->url($m, '/agreements'), $extra + [
            'frequency' => 'fortnightly', 'expected_months' => 3, 'communication' => 'Messages in YTP between sessions.',
            'ground_rules' => MentorshipAgreement::DEFAULT_GROUND_RULES, 'goals' => $goals,
        ]);
    }

    /** An accepted agreement with one goal; returns the goal id. */
    private function agreed(User $mentor, User $mentee, Mentorship $m): string
    {
        $this->propose($mentor, $m, [['title' => 'Find a first engineering job']])->assertCreated();
        $this->actingAsFresh($mentee)->postJson('/api/v1/mentorship/agreements/'.MentorshipAgreement::where('mentorship_id', $m->id)->value('id').'/accept')->assertOk();

        return MentorshipGoal::where('mentorship_id', $m->id)->value('id');
    }

    private function milestone(User $user, string $goal, string $title = 'Send five applications'): string
    {
        $this->actingAsFresh($user)->postJson("/api/v1/mentorship/goals/{$goal}/milestones", ['title' => $title, 'done_means' => 'Five sent'])->assertCreated();

        return MentorshipMilestone::where('goal_id', $goal)->where('title', $title)->value('id');
    }

    private function act(User $user, string $milestone, string $action, ?string $comment = null): TestResponse
    {
        return $this->actingAsFresh($user)->postJson("/api/v1/mentorship/milestones/{$milestone}/{$action}", array_filter(['comment' => $comment]));
    }

    private function sessionCall(User $user, string $session, string $action, array $body = []): TestResponse
    {
        return $this->actingAsFresh($user)->postJson("/api/v1/mentorship/sessions/{$session}/{$action}", $body);
    }

    /** A proposed session; returns its id. */
    private function proposeSession(User $user, Mentorship $m, string $at, int $minutes = 60): string
    {
        return $this->actingAsFresh($user)->postJson($this->url($m, '/sessions'), ['mode' => 'propose', 'starts_at' => $at, 'duration_minutes' => $minutes])
            ->assertCreated()->json('data.id');
    }

    /** A scheduled session: the mentor proposes and the mentee confirms. */
    private function scheduled(User $mentor, User $mentee, Mentorship $m, string $at, int $minutes = 60): string
    {
        $id = $this->proposeSession($mentor, $m, $at, $minutes);
        $this->sessionCall($mentee, $id, 'confirm')->assertOk()->assertJsonPath('data.status', 'scheduled');

        return $id;
    }

    private function weekly(User $mentor, string $from = '09:00', string $to = '11:00'): void
    {
        $profile = MentorProfile::where('user_id', $mentor->id)->firstOrFail();
        foreach (range(1, 7) as $day) {
            MentorAvailabilityRule::create(['mentor_profile_id' => $profile->id, 'weekday' => $day, 'starts_at' => $from, 'ends_at' => $to]);
        }
    }

    private function sentKind(User $to, string $kind): void
    {
        Notification::assertSentTo($to, OpportunityNotice::class, fn ($n) => $n->kind === $kind);
    }

    /* Pause and the agreement ------------------------------------------------------------------ */

    public function test_pause_and_resume_tell_the_other_person(): void
    {
        [$mentor, $mentee, $m] = $this->pair();
        $this->actingAsFresh($mentee)->postJson($this->url($m, '/pause'), ['note' => 'Exams this month'])->assertOk()
            ->assertJsonPath('data.status', 'paused')->assertJsonPath('data.can', ['resume', 'end']);
        $this->sentKind($mentor, 'mentorship_paused');
        $this->actingAsFresh($mentee)->postJson($this->url($m, '/pause'))->assertJsonValidationErrors('mentorship');
        $this->actingAsFresh($mentor)->postJson($this->url($m, '/resume'))->assertOk()->assertJsonPath('data.status', 'active');
        $this->sentKind($mentee, 'mentorship_resumed');
        $this->assertSame(['paused', 'resumed'], DB::table('mentorship_events')->where('mentorship_id', $m->id)->orderBy('id')->pluck('event')->all());
        // Nobody else can see or change it.
        $stranger = $this->user('youth');
        $this->actingAsFresh($stranger)->getJson($this->url($m))->assertNotFound();
        $this->actingAsFresh($stranger)->postJson($this->url($m, '/pause'))->assertNotFound();
    }

    public function test_agreement_versions_changes_and_goals(): void
    {
        [$mentor, $mentee, $m] = $this->pair();
        // The mentor proposes the first version.
        $this->propose($mentee, $m, [['title' => 'Get a job']])->assertJsonValidationErrors('agreement');
        $this->propose($mentor, $m, [['title' => 'Find a first engineering job'], ['title' => 'Improve my CV']])->assertCreated()
            ->assertJsonPath('data.proposal.version', 1)->assertJsonPath('data.proposal.you_accepted', true)->assertJsonPath('data.proposal.can_answer', false)
            ->assertJsonPath('online_only_warning', null);
        $this->sentKind($mentee, 'mentorship_agreement_proposed');
        $v1 = MentorshipAgreement::where('mentorship_id', $m->id)->value('id');
        $this->actingAsFresh($mentor)->postJson("/api/v1/mentorship/agreements/{$v1}/accept")->assertJsonValidationErrors('agreement');

        $this->actingAsFresh($mentee)->postJson("/api/v1/mentorship/agreements/{$v1}/request-changes", ['comment' => 'Please meet weekly'])->assertOk()
            ->assertJsonPath('data.proposal.status', 'changes_requested');
        $this->sentKind($mentor, 'mentorship_agreement_changes');
        $this->propose($mentor, $m, [['title' => 'Find a first engineering job'], ['title' => 'Improve my CV']], ['frequency' => 'weekly'])->assertCreated();
        $this->assertSame('withdrawn', MentorshipAgreement::find($v1)->status);
        $v2 = MentorshipAgreement::where('mentorship_id', $m->id)->where('version', 2)->value('id');
        $this->actingAsFresh($mentee)->postJson("/api/v1/mentorship/agreements/{$v2}/accept")->assertOk()
            ->assertJsonPath('data.agreement.version', 2)->assertJsonPath('data.agreement.frequency', 'weekly')->assertJsonPath('data.proposal', null)
            ->assertJsonCount(2, 'data.goals');
        $this->sentKind($mentor, 'mentorship_agreement_accepted');

        // Later either may propose: the mentee keeps one goal, drops the other and adds one.
        $kept = MentorshipGoal::where('mentorship_id', $m->id)->where('title', 'Find a first engineering job')->value('id');
        $this->propose($mentee, $m, [['id' => $kept, 'title' => 'Find a first civil engineering job'], ['title' => 'Prepare for interviews']],
            ['ground_rules' => 'We can come to my office in Kitwe when it suits us both.'])->assertCreated()
            ->assertJsonPath('online_only_warning', fn ($w) => is_string($w) && str_contains($w, 'online'));
        $this->propose($mentee, $m, [['id' => (string) Str::uuid(), 'title' => 'Unknown goal']])->assertJsonValidationErrors('goals.0.id');
        $v3 = MentorshipAgreement::where('mentorship_id', $m->id)->where('version', 3)->value('id');
        $this->actingAsFresh($mentor)->postJson("/api/v1/mentorship/agreements/{$v3}/accept")->assertOk()
            ->assertJsonPath('data.agreement.version', 3)->assertJsonPath('data.agreement_history.0.version', 2);
        $this->assertSame('superseded', MentorshipAgreement::find($v2)->status);
        $this->assertSame(['Find a first civil engineering job', 'Prepare for interviews'],
            MentorshipGoal::where('mentorship_id', $m->id)->where('status', 'active')->orderBy('position')->pluck('title')->all());
        $this->assertSame(1, MentorshipGoal::where('mentorship_id', $m->id)->where('status', 'dropped')->count());
        $this->assertSame($kept, MentorshipGoal::where('mentorship_id', $m->id)->where('position', 0)->where('status', 'active')->value('id'));
        $this->assertSame(1, MentorshipAgreement::where('mentorship_id', $m->id)->where('status', 'accepted')->count());

        $this->actingAsFresh($this->user('youth'))->postJson("/api/v1/mentorship/agreements/{$v3}/accept")->assertNotFound();
        // Too many goals are refused.
        $this->propose($mentor, $m, array_fill(0, 6, ['title' => 'A goal']))->assertJsonValidationErrors('goals');
    }

    /* Milestones (H23) ------------------------------------------------------------------------- */

    public function test_milestones_are_achieved_only_when_the_mentee_confirms(): void
    {
        [$mentor, $mentee, $m] = $this->pair();
        $goal = $this->agreed($mentor, $mentee, $m);

        $planned = $this->milestone($mentor, $goal);
        $suggested = $this->milestone($mentee, $goal, 'Ask for a referral');
        $this->assertSame(['planned', 'suggested'], [MentorshipMilestone::find($planned)->status, MentorshipMilestone::find($suggested)->status]);
        $this->act($mentee, $suggested, 'accept-suggestion')->assertJsonValidationErrors('milestone');
        $this->act($mentor, $suggested, 'accept-suggestion')->assertOk();

        $this->act($mentee, $planned, 'start')->assertJsonValidationErrors('milestone');
        $this->act($mentor, $planned, 'start')->assertOk();
        $this->act($mentor, $planned, 'mark-done', 'All five sent')->assertOk();
        $this->assertSame('marked_done', MentorshipMilestone::find($planned)->status);
        $this->sentKind($mentee, 'mentorship_milestone_confirm');
        $this->act($mentor, $planned, 'confirm')->assertJsonValidationErrors('milestone');
        $this->act($mentee, $planned, 'return')->assertJsonValidationErrors('comment');
        $this->act($mentee, $planned, 'return', 'Only four were sent')->assertOk();
        $this->assertSame('in_progress', MentorshipMilestone::find($planned)->status);
        $this->act($mentor, $planned, 'mark-done')->assertOk();
        $this->act($mentee, $planned, 'confirm')->assertOk();
        $achieved = MentorshipMilestone::find($planned);
        $this->assertSame(['achieved', $mentee->id], [$achieved->status, $achieved->confirmed_by]);

        // The mentee marking it done is their confirmation; the mentor acknowledges it.
        $this->act($mentee, $suggested, 'mark-done', 'Referral asked')->assertOk();
        $this->assertSame('achieved', MentorshipMilestone::find($suggested)->status);
        $this->sentKind($mentor, 'mentorship_milestone_achieved');
        $shown = $this->act($mentor, $suggested, 'acknowledge')->assertOk();
        $this->assertSame(['achieved' => 2, 'total' => 2], $shown->json('data.goals.0.progress'));
        $this->act($mentor, $suggested, 'acknowledge')->assertJsonValidationErrors('milestone');

        // Achieved cannot be dropped; dropping needs a reason.
        $this->act($mentor, $planned, 'drop', 'No longer needed')->assertJsonValidationErrors('milestone');
        $third = $this->milestone($mentor, $goal, 'Join a professional body');
        $this->act($mentor, $third, 'drop')->assertJsonValidationErrors('comment');
        $this->act($mentor, $third, 'drop', 'Not this year')->assertOk();
        $this->assertGreaterThan(8, DB::table('mentorship_milestone_events')->count());
        $this->assertSame(1, AuditLog::where('action', 'mentorship.milestone.confirm')->count());

        // At most ten per goal (dropped ones do not count).
        foreach (range(1, 8) as $i) {
            $this->milestone($mentor, $goal, "Step {$i}");
        }
        $this->actingAsFresh($mentor)->postJson("/api/v1/mentorship/goals/{$goal}/milestones", ['title' => 'One too many'])->assertJsonValidationErrors('goal');
        $this->actingAsFresh($this->user('youth'))->postJson("/api/v1/mentorship/goals/{$goal}/milestones", ['title' => 'Stranger'])->assertNotFound();
    }

    /* Free times and booking (L3) -------------------------------------------------------------- */

    public function test_free_times_follow_availability_days_off_and_both_calendars(): void
    {
        [$mentor, $mentee, $m] = $this->pair();
        $this->actingAsFresh($mentee)->getJson($this->url($m, '/free-times'))->assertOk()->assertJsonCount(0, 'data');
        $this->weekly($mentor);
        // 09:00-11:00 in Lusaka is 07:00-09:00 UTC: two hour-long times a day, 5 to 31 January.
        $this->actingAsFresh($mentee)->getJson($this->url($m, '/free-times'))->assertOk()->assertJsonCount(54, 'data')
            ->assertJsonPath('data.0.starts_at', '2027-01-05T07:00:00Z')->assertJsonPath('session_minutes', 60);

        $this->actingAsFresh($mentor)->putJson('/api/v1/mentorship/mentor-profile/booking', ['session_minutes' => 60, 'days_off' => ['2027-01-10']])->assertOk()
            ->assertJsonPath('data.days_off', ['2027-01-10']);
        $this->actingAsFresh($mentor)->putJson('/api/v1/mentorship/mentor-profile/booking', ['session_minutes' => 50, 'days_off' => ['2027-01-01']])
            ->assertJsonValidationErrors(['session_minutes', 'days_off.0']);
        $this->actingAsFresh($mentee)->getJson('/api/v1/mentorship/mentor-profile/booking')->assertForbidden();
        $this->actingAsFresh($mentee)->getJson($this->url($m, '/free-times'))->assertJsonCount(52, 'data');

        // The mentee books one; it is scheduled at once and leaves the list.
        $this->actingAsFresh($mentor)->postJson($this->url($m, '/sessions'), ['mode' => 'book', 'starts_at' => '2027-01-05T07:00:00Z'])->assertJsonValidationErrors('starts_at');
        $booked = $this->actingAsFresh($mentee)->postJson($this->url($m, '/sessions'), ['mode' => 'book', 'starts_at' => '2027-01-05T09:00:00+02:00', 'title' => 'CV review'])
            ->assertCreated()->assertJsonPath('data.status', 'scheduled')->assertJsonPath('data.booked', true)->assertJsonPath('data.ends_at', '2027-01-05T08:00:00Z');
        $this->sentKind($mentor, 'mentorship_session_booked');
        $this->assertSame(['accepted', 'accepted'], MentorshipSessionParticipant::where('session_id', $booked->json('data.id'))->pluck('response')->all());
        $this->actingAsFresh($mentee)->postJson($this->url($m, '/sessions'), ['mode' => 'book', 'starts_at' => '2027-01-05T07:00:00Z'])->assertJsonValidationErrors('starts_at');
        $this->actingAsFresh($mentee)->postJson($this->url($m, '/sessions'), ['mode' => 'book', 'starts_at' => '2027-01-05T07:30:00Z'])->assertJsonValidationErrors('starts_at');
        $this->actingAsFresh($mentee)->getJson($this->url($m, '/free-times'))->assertJsonCount(51, 'data');

        // The mentee's time with another mentor is busy too.
        [$other] = $this->pair();
        $second = Mentorship::create(['mentor_id' => $other->id, 'mentee_id' => $mentee->id, 'status' => 'active', 'started_at' => now()]);
        $this->proposeSession($other, $second, '2027-01-06T07:30:00Z');
        $this->actingAsFresh($mentee)->getJson($this->url($m, '/free-times'))->assertJsonCount(49, 'data');
    }

    public function test_proposals_limits_and_a_paused_mentorship(): void
    {
        [$mentor, $mentee, $m] = $this->pair();
        $first = $this->proposeSession($mentor, $m, '2027-01-06T10:00:00Z');
        $this->sentKind($mentee, 'mentorship_session_proposed');
        $this->sessionCall($mentor, $first, 'confirm')->assertJsonValidationErrors('session');
        $this->sessionCall($mentee, $first, 'confirm')->assertOk()->assertJsonPath('data.status', 'scheduled');
        $this->sentKind($mentor, 'mentorship_session_confirmed');

        $post = fn (array $body) => $this->actingAsFresh($mentee)->postJson($this->url($m, '/sessions'), $body + ['mode' => 'propose', 'duration_minutes' => 60]);
        $post(['starts_at' => '2027-01-04T20:00:00Z'])->assertJsonValidationErrors('starts_at');
        $post(['starts_at' => '2027-04-10T10:00:00Z'])->assertJsonValidationErrors('starts_at');
        $post(['starts_at' => '2027-01-08T10:00:00Z', 'duration_minutes' => 20])->assertJsonValidationErrors('duration_minutes');
        $post(['starts_at' => '2027-01-06T10:30:00Z'])->assertJsonValidationErrors('starts_at');

        $declined = $this->proposeSession($mentee, $m, '2027-01-07T10:00:00Z');
        $this->sessionCall($mentor, $declined, 'decline', ['note' => 'I am travelling'])->assertOk()
            ->assertJsonPath('data.status', 'cancelled')->assertJsonPath('data.cancellation.kind', 'declined');
        $this->sentKind($mentee, 'mentorship_session_declined');

        foreach (['2027-01-07T10:00:00Z', '2027-01-08T10:00:00Z', '2027-01-09T10:00:00Z'] as $at) {
            $this->proposeSession($mentee, $m, $at);
        }
        $post(['starts_at' => '2027-01-11T10:00:00Z'])->assertJsonValidationErrors('starts_at');

        // While paused nothing new is arranged; proposals cannot be confirmed.
        $waiting = MentorshipSession::where('mentorship_id', $m->id)->where('status', 'proposed')->value('id');
        $this->actingAsFresh($mentor)->postJson($this->url($m, '/pause'))->assertOk()->assertJsonPath('data.can', ['resume', 'end', 'propose-agreement']);
        $this->sessionCall($mentor, $waiting, 'confirm')->assertJsonValidationErrors('mentorship');
        $this->sessionCall($mentee, $first, 'reschedule', ['starts_at' => '2027-01-12T10:00:00Z'])->assertJsonValidationErrors('mentorship');
        $this->actingAsFresh($mentee)->getJson($this->url($m, '/free-times'))->assertJsonCount(0, 'data');
        $this->sessionCall($mentee, $first, 'cancel')->assertOk();
    }

    public function test_reschedule_cancel_outcome_and_dispute(): void
    {
        [$mentor, $mentee, $m] = $this->pair();
        $main = $this->scheduled($mentor, $mentee, $m, '2027-01-07T10:00:00Z');
        $late = $this->scheduled($mentor, $mentee, $m, '2027-01-06T10:00:00Z');
        $missed = $this->scheduled($mentor, $mentee, $m, '2027-01-07T12:00:00Z');
        $this->actingAsFresh($mentee)->getJson('/api/v1/mentorship/mentorships')->assertJsonPath('data.0.next_session_at', '2027-01-06T10:00:00Z')
            ->assertJsonPath('data.0.milestones_waiting', 0);

        $this->sessionCall($mentee, $main, 'reschedule', ['starts_at' => '2027-01-08T10:00:00Z', 'note' => 'Exam moved'])->assertOk()
            ->assertJsonPath('data.status', 'reschedule_requested')->assertJsonPath('data.reschedule.by_you', true);
        $this->sentKind($mentor, 'mentorship_session_reschedule_requested');
        $this->sessionCall($mentee, $main, 'accept-reschedule')->assertJsonValidationErrors('session');
        $this->sessionCall($mentor, $main, 'accept-reschedule')->assertOk()->assertJsonPath('data.starts_at', '2027-01-08T10:00:00Z');
        $this->assertSame(1, MentorshipSession::find($main)->sequence);
        $this->sessionCall($mentor, $main, 'reschedule', ['starts_at' => '2027-01-09T10:00:00Z', 'duration_minutes' => 90])->assertOk();
        $this->sessionCall($mentee, $main, 'decline-reschedule')->assertOk()->assertJsonPath('data.starts_at', '2027-01-08T10:00:00Z')
            ->assertJsonPath('data.duration_minutes', 60)->assertJsonPath('data.reschedule', null);
        $this->assertSame(1, MentorshipSession::find($main)->sequence);

        // Cancelling less than 24 hours before is recorded as late.
        $this->travelTo(CarbonImmutable::parse('2027-01-05 20:00:00', 'UTC'));
        $this->sessionCall($mentee, $late, 'cancel', ['reason' => 'Unwell'])->assertOk()->assertJsonPath('data.cancellation.late', true)
            ->assertJsonPath('data.cancellation.by_you', true);
        $this->sentKind($mentor, 'mentorship_session_cancelled');
        $this->sessionCall($mentor, $main, 'outcome', ['outcome' => 'completed'])->assertJsonValidationErrors('session');

        // After the end either records the outcome; only the other may dispute, within 7 days.
        $this->travelTo(CarbonImmutable::parse('2027-01-08 13:30:00', 'UTC'));
        $this->sessionCall($mentor, $main, 'outcome', ['outcome' => 'completed'])->assertOk()->assertJsonPath('data.status', 'completed');
        $this->sessionCall($mentor, $main, 'dispute', ['note' => 'Changed my mind'])->assertJsonValidationErrors('session');
        $this->sessionCall($mentee, $main, 'dispute', ['note' => 'The mentor did not join'])->assertOk()->assertJsonPath('data.status', 'disputed');
        $this->sessionCall($mentee, $missed, 'outcome', ['outcome' => 'missed'])->assertOk()->assertJsonPath('data.status', 'missed');
        $this->sessionCall($mentee, $missed, 'cancel')->assertJsonValidationErrors('session');
        $this->travelTo(CarbonImmutable::parse('2027-01-16 14:00:00', 'UTC'));
        $this->sessionCall($mentor, $missed, 'dispute', ['note' => 'I was there'])->assertJsonValidationErrors('session');
        $this->actingAsFresh($this->user('youth'))->postJson("/api/v1/mentorship/sessions/{$main}/dispute", ['note' => 'Not mine'])->assertNotFound();
    }

    /* The meeting link (H9, L2) and the calendar file ------------------------------------------ */

    public function test_the_meeting_link_is_checked_and_shown_only_to_accepted_participants(): void
    {
        [$mentor, $mentee, $m] = $this->pair();
        $id = $this->proposeSession($mentee, $m, '2027-01-06T10:00:00Z');
        $link = fn (User $u, ?string $url) => $this->actingAsFresh($u)->putJson("/api/v1/mentorship/sessions/{$id}/link", ['meeting_link' => $url]);
        foreach (['https://evil.example.com/meet', 'http://meet.google.com/abc-defg-hij', 'https://user@meet.google.com/abc', 'https://meet.google.com.evil.com/x', 'not a link'] as $bad) {
            $link($mentor, $bad)->assertJsonValidationErrors('meeting_link');
        }
        $link($mentee, 'https://meet.google.com/abc-defg-hij')->assertJsonValidationErrors('meeting_link');
        $link($mentor, 'https://meet.google.com/abc-defg-hij')->assertOk()->assertJsonPath('data.provider', 'Google Meet')
            // The mentor has not yet confirmed the mentee's proposed time.
            ->assertJsonPath('data.meeting_link', null)->assertJsonPath('data.has_link', true);
        $this->actingAsFresh($mentee)->getJson("/api/v1/mentorship/sessions/{$id}")->assertOk()->assertJsonPath('data.meeting_link', 'https://meet.google.com/abc-defg-hij');
        $this->sessionCall($mentor, $id, 'confirm')->assertOk()->assertJsonPath('data.meeting_link', 'https://meet.google.com/abc-defg-hij');
        $link($mentor, 'https://us02web.zoom.us/j/123456')->assertOk()->assertJsonPath('data.provider', 'Zoom');

        // Lists, history, audit, the calendar file and the download never carry it.
        $detail = $this->actingAsFresh($mentee)->getJson($this->url($m))->assertOk()->assertJsonPath('data.upcoming.0.has_link', true);
        $this->assertStringNotContainsString('zoom.us', $detail->getContent());
        $this->assertSame(['proposed', 'link_added', 'confirmed', 'link_changed'], DB::table('mentorship_session_events')->where('session_id', $id)->orderBy('id')->pluck('event')->all());
        $this->assertStringNotContainsString('zoom.us', AuditLog::all()->toJson());
        $this->assertStringNotContainsString('meet.google', AuditLog::all()->toJson());
        $ics = $this->actingAsFresh($mentee)->get("/api/v1/mentorship/sessions/{$id}/calendar.ics")->assertOk();
        $this->assertStringStartsWith('text/calendar', $ics->headers->get('Content-Type'));
        $body = $ics->getContent();
        $this->assertStringContainsString("UID:mentorship-session-{$id}@ytp", $body);
        $this->assertStringContainsString('DTSTART:20270106T100000Z', $body);
        $this->assertStringContainsString('SEQUENCE:0', $body);
        $this->assertStringContainsString("/app/mentorship/sessions/{$id}", str_replace("\r\n ", '', $body));
        $this->assertStringNotContainsString('zoom', $body);
        $this->assertStringNotContainsString('zoom.us', $this->actingAsFresh($mentee)->getJson('/api/v1/me/data-export')->assertOk()->getContent());

        $stranger = $this->user('youth');
        $this->actingAsFresh($stranger)->getJson("/api/v1/mentorship/sessions/{$id}")->assertNotFound();
        $this->actingAsFresh($stranger)->get("/api/v1/mentorship/sessions/{$id}/calendar.ics")->assertNotFound();

        // A provider switched off takes no new links; removing the link is always possible.
        MeetingProvider::where('name', 'Zoom')->update(['active' => false]);
        $link($mentor, 'https://zoom.us/j/999')->assertJsonValidationErrors('meeting_link');
        $link($mentor, null)->assertOk()->assertJsonPath('data.has_link', false);
    }

    public function test_staff_manage_the_meeting_providers(): void
    {
        $admin = $this->user('iaz_admin');
        $this->actingAsFresh($admin)->getJson('/api/v1/admin/mentorship/meeting-providers')->assertOk()
            ->assertJsonPath('data.*.name', ['Google Meet', 'Zoom', 'Microsoft Teams']);
        $this->actingAsFresh($admin)->postJson('/api/v1/admin/mentorship/meeting-providers', ['name' => 'Jitsi', 'hosts' => ['https://meet.jit.si'], 'active' => true])
            ->assertJsonValidationErrors('hosts.0');
        $this->actingAsFresh($admin)->postJson('/api/v1/admin/mentorship/meeting-providers', ['name' => 'Zoom', 'hosts' => ['zoom.example.com'], 'active' => true])
            ->assertJsonValidationErrors('name');
        $id = $this->actingAsFresh($admin)->postJson('/api/v1/admin/mentorship/meeting-providers', ['name' => 'Jitsi', 'hosts' => [' MEET.JIT.SI '], 'active' => true])
            ->assertCreated()->assertJsonPath('data.hosts', ['meet.jit.si'])->json('data.id');
        $this->actingAsFresh($admin)->putJson("/api/v1/admin/mentorship/meeting-providers/{$id}", ['name' => 'Jitsi Meet', 'hosts' => ['meet.jit.si'], 'active' => false])
            ->assertOk()->assertJsonPath('data.active', false);
        $this->assertSame(2, AuditLog::where('action', 'like', 'mentorship.meeting_provider.%')->count());
        $this->actingAsFresh($this->user('youth'))->getJson('/api/v1/admin/mentorship/meeting-providers')->assertForbidden();
        $this->actingAsFresh($this->user('mentor'))->postJson('/api/v1/admin/mentorship/meeting-providers', ['name' => 'X', 'hosts' => ['x.com'], 'active' => true])->assertForbidden();
    }

    /* The scheduled job (L7) ------------------------------------------------------------------- */

    public function test_the_job_lapses_proposals_and_reminds_once(): void
    {
        [$mentor, $mentee, $m] = $this->pair();
        $unconfirmed = $this->proposeSession($mentor, $m, '2027-01-05T07:00:00Z');
        $soon = $this->scheduled($mentor, $mentee, $m, '2027-01-05T12:00:00Z');
        $moving = $this->scheduled($mentor, $mentee, $m, '2027-01-06T12:00:00Z');
        $this->sessionCall($mentee, $moving, 'reschedule', ['starts_at' => '2027-01-07T12:00:00Z'])->assertOk();
        Notification::fake();

        $this->travelTo(CarbonImmutable::parse('2027-01-05 07:30:00', 'UTC'));
        $this->artisan('ytp:mentorship-sessions')->expectsOutput('Lapsed: 1; reminders: 2')->assertSuccessful();
        $this->assertSame(['cancelled', 'not_confirmed'], [MentorshipSession::find($unconfirmed)->status, MentorshipSession::find($unconfirmed)->cancel_kind]);
        $this->sentKind($mentor, 'mentorship_session_declined');
        $this->sentKind($mentee, 'mentorship_session_reminder');
        $this->sentKind($mentor, 'mentorship_session_reminder');
        Notification::assertNotSentTo($mentee, OpportunityNotice::class, fn ($n) => str_contains(implode(' ', $n->lines), 'meet.'));
        $this->assertSame(2, MentorshipSessionParticipant::where('session_id', $soon)->whereNotNull('reminded_at')->count());
        $this->artisan('ytp:mentorship-sessions')->expectsOutput('Lapsed: 0; reminders: 0')->assertSuccessful();

        // A reschedule request not answered before the session begins lapses; the session keeps its time.
        $this->travelTo(CarbonImmutable::parse('2027-01-06 12:30:00', 'UTC'));
        $this->artisan('ytp:mentorship-sessions')->expectsOutput('Lapsed: 1; reminders: 0')->assertSuccessful();
        $this->assertSame(['scheduled', null], [MentorshipSession::find($moving)->status, MentorshipSession::find($moving)->reschedule_starts_at]);
        $this->assertTrue(DB::table('mentorship_session_events')->where('session_id', $moving)->where('event', 'reschedule_lapsed')->exists());
    }

    /* Ending, blocking and deletion ------------------------------------------------------------ */

    public function test_ending_blocking_and_deleting_cancel_upcoming_sessions(): void
    {
        [$mentor, $mentee, $m] = $this->pair();
        $id = $this->scheduled($mentor, $mentee, $m, '2027-01-06T10:00:00Z');
        Notification::fake();
        $this->actingAsFresh($mentee)->postJson($this->url($m, '/end'), ['note' => 'Thank you'])->assertOk();
        $this->assertSame(['cancelled', 'mentorship_ended'], [MentorshipSession::find($id)->status, MentorshipSession::find($id)->cancel_kind]);
        $this->sentKind($mentor, 'mentorship_session_cancelled');
        $this->actingAsFresh($mentee)->getJson("/api/v1/mentorship/sessions/{$id}")->assertOk()->assertJsonPath('data.can', []);

        [$mentor2, $mentee2, $m2] = $this->pair();
        $blockedSession = $this->scheduled($mentor2, $mentee2, $m2, '2027-01-06T10:00:00Z');
        Notification::fake();
        $this->actingAsFresh($mentor2)->postJson('/api/v1/mentorship/blocks', ['from' => 'mentorship', 'id' => $m2->id])->assertCreated();
        $this->assertSame('mentorship_ended', MentorshipSession::find($blockedSession)->cancel_kind);
        $this->sentKind($mentee2, 'mentorship_session_cancelled');
        Notification::assertNotSentTo($mentee2, OpportunityNotice::class, fn ($n) => str_contains(strtolower(implode(' ', $n->lines)), 'block'));
        $this->actingAsFresh($mentee2)->getJson("/api/v1/mentorship/sessions/{$blockedSession}")->assertJsonPath('data.cancellation.reason', null);

        [$mentor3, $mentee3, $m3] = $this->pair();
        $kept = $this->scheduled($mentor3, $mentee3, $m3, '2027-01-06T10:00:00Z');
        Notification::fake();
        app(AccountDeletionService::class)->delete($mentee3);
        $this->assertSame('cancelled', MentorshipSession::find($kept)->status);
        $this->sentKind($mentor3, 'mentorship_session_cancelled');
        $this->assertSame(1, MentorshipSessionParticipant::where('session_id', $kept)->whereNull('user_id')->count());
        $this->actingAsFresh($mentor3)->getJson("/api/v1/mentorship/sessions/{$kept}")->assertOk()->assertJsonPath('data.mentorship.other', 'Deleted account');
    }

    public function test_the_data_download_has_the_work_without_links(): void
    {
        [$mentor, $mentee, $m] = $this->pair();
        $goal = $this->agreed($mentor, $mentee, $m);
        $this->milestone($mentor, $goal);
        $id = $this->scheduled($mentor, $mentee, $m, '2027-01-06T10:00:00Z');
        $this->actingAsFresh($mentor)->putJson("/api/v1/mentorship/sessions/{$id}/link", ['meeting_link' => 'https://teams.microsoft.com/l/meetup-join/abc'])->assertOk();

        $export = $this->actingAsFresh($mentee)->getJson('/api/v1/me/data-export')->assertOk()
            ->assertJsonPath('mentorship.mentorships.0.agreements.0.version', 1)
            ->assertJsonPath('mentorship.mentorships.0.goals.0.milestones.0.title', 'Send five applications')
            ->assertJsonPath('mentorship.mentorships.0.sessions.0.status', 'scheduled');
        $this->assertStringNotContainsString('teams.microsoft', $export->getContent());
    }

    /* Database guards -------------------------------------------------------------------------- */

    public function test_database_guards_and_no_location_columns(): void
    {
        [$mentor, $mentee, $m] = $this->pair();
        $goal = $this->agreed($mentor, $mentee, $m);
        $milestone = $this->milestone($mentor, $goal);
        $session = $this->scheduled($mentor, $mentee, $m, '2027-01-06T10:00:00Z');
        $refused = function (callable $statement, string $what): void {
            try {
                DB::transaction($statement);
                $this->fail("The database allowed: {$what}");
            } catch (QueryException) {
                $this->assertTrue(true);
            }
        };
        $row = fn (array $over) => $over + ['id' => (string) Str::uuid(), 'mentorship_id' => $m->id, 'goal_id' => $goal, 'title' => 'X',
            'status' => 'planned', 'position' => 5, 'created_at' => now(), 'updated_at' => now()];

        $refused(fn () => DB::table('mentorship_milestones')->insert($row(['status' => 'achieved', 'confirmed_by' => $mentee->id, 'confirmed_at' => now()])), 'insert achieved');
        $refused(fn () => DB::table('mentorship_milestones')->where('id', $milestone)->update(['status' => 'achieved', 'confirmed_by' => $mentor->id, 'confirmed_at' => now()]), 'mentor confirms');
        $refused(fn () => DB::table('mentorship_milestones')->where('id', $milestone)->update(['status' => 'dropped']), 'drop without reason');
        DB::table('mentorship_milestones')->where('id', $milestone)->update(['status' => 'achieved', 'confirmed_by' => $mentee->id, 'confirmed_at' => now()]);
        $refused(fn () => DB::table('mentorship_milestones')->where('id', $milestone)->update(['status' => 'in_progress']), 'undo achieved');

        $refused(fn () => MentorshipAgreement::create(['mentorship_id' => $m->id, 'version' => 9, 'status' => 'accepted', 'frequency' => 'weekly', 'expected_months' => 1,
            'ground_rules' => 'Rules', 'goals' => [['title' => 'G']], 'proposed_by' => $mentor->id]), 'two accepted agreements');
        $refused(fn () => DB::table('mentorship_sessions')->insert(['id' => (string) Str::uuid(), 'mentorship_id' => $m->id, 'kind' => 'one_to_one',
            'organiser_id' => $mentor->id, 'title' => 'Twin', 'starts_at' => '2027-01-06 10:00:00', 'duration_minutes' => 60, 'ends_at' => '2027-01-06 11:00:00',
            'status' => 'scheduled', 'booked' => false, 'sequence' => 0, 'created_at' => now(), 'updated_at' => now()]), 'same organiser, same start');
        $refused(fn () => DB::table('mentorship_sessions')->where('id', $session)->update(['meeting_link' => 'http://meet.google.com/x',
            'meeting_provider_id' => MeetingProvider::where('name', 'Google Meet')->value('id')]), 'plain http link');
        $refused(fn () => DB::table('mentorship_sessions')->where('id', $session)->update(['meeting_link' => 'https://meet.google.com/x']), 'link without provider');
        $refused(fn () => DB::table('mentorship_sessions')->where('id', $session)->update(['duration_minutes' => 20]), 'odd duration');
        $refused(fn () => DB::table('mentorship_session_events')->where('session_id', $session)->update(['event' => 'changed']), 'edit session history');
        $refused(fn () => DB::table('mentorship_session_events')->where('session_id', $session)->delete(), 'delete session history');
        $refused(fn () => DB::table('mentorship_milestone_events')->where('milestone_id', $milestone)->delete(), 'delete milestone history');
        $refused(fn () => DB::table('mentorship_events')->where('mentorship_id', $m->id)->update(['note' => 'x']), 'edit mentorship history');
        $refused(fn () => DB::table('mentor_profiles')->where('user_id', $mentor->id)->update(['session_minutes' => 90]), 'session length 90');

        $tables = ['mentorship_events', 'mentorship_agreements', 'mentorship_goals', 'mentorship_milestones', 'mentorship_milestone_events', 'meeting_providers',
            'mentor_days_off', 'mentorship_sessions', 'mentorship_session_participants', 'mentorship_session_events'];
        foreach ($tables as $table) {
            foreach (['address', 'location', 'venue', 'town', 'province_id', 'phone', 'email', 'date_of_birth', 'nrc', 'gender'] as $column) {
                $this->assertFalse(Schema::hasColumn($table, $column), "{$table}.{$column}");
            }
        }
        $this->assertSame(['Google Meet', 'Zoom', 'Microsoft Teams'], MeetingProvider::orderBy('position')->pluck('name')->all());
    }
}
