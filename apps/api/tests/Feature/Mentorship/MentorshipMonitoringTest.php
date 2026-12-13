<?php

namespace Tests\Feature\Mentorship;

use App\Models\User;
use App\Modules\Identity\Services\AccountDeletionService;
use App\Modules\Mentorship\Models\MentorProfile;
use App\Modules\Mentorship\Models\Mentorship;
use App\Modules\Mentorship\Models\MentorshipCheckin;
use App\Modules\Mentorship\Models\MentorshipFeedback;
use App\Modules\Mentorship\Models\MentorshipInactivity;
use App\Modules\Mentorship\Models\MentorshipReport;
use App\Modules\Mentorship\Models\MentorshipSession;
use App\Modules\Mentorship\Models\MentorshipSetting;
use App\Modules\Mentorship\Models\MentorTopic;
use App\Modules\Opportunities\Notifications\OpportunityNotice;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Identity\IdentityTestCase;

/** M7.9b "Feedback, check-ins, inactivity, monitoring and settings" (M7_9_PLAN §4, D-202, T10 to T16). */
class MentorshipMonitoringTest extends IdentityTestCase
{
    private const NOW = '2027-03-01 08:00:00';

    /** T14: what monitoring must never read. Kept here, not in app/, so the H30 scan stays exact. */
    private const NEVER_READ = [
        'mentorship_private_notes', 'mentorship_shared_notes', 'mentorship_shared_note_versions', 'mentorship_reflections',
        'mentorship_session_agenda_items', 'mentorship_messages', 'mentorship_feedback"."comment', '"comment" from "mentorship_feedback',
    ];

    private string $topic;

    protected function setUp(): void
    {
        parent::setUp();
        RateLimiter::for('mentorship-writes', fn () => Limit::none());
        RateLimiter::for('organisation-review', fn () => Limit::none());
        $this->travelTo(CarbonImmutable::parse(self::NOW, 'UTC'));
        $this->topic = MentorTopic::active()->value('id');
    }

    private function declared(User $user): User
    {
        $user->forceFill(['mentorship_adult_declared_at' => now()])->save();

        return $user;
    }

    private function mentor(): User
    {
        $mentor = $this->declared($this->user('mentor', 'youth'));
        $profile = MentorProfile::create(['user_id' => $mentor->id, 'headline' => 'Engineer mentoring graduates', 'bio' => str_repeat('Experienced mentor. ', 3),
            'max_active_mentees' => 10, 'discoverable' => true]);
        $profile->forceFill(['status' => 'published', 'published_at' => now()])->save();
        $profile->topics()->sync([$this->topic]);

        return $mentor;
    }

    private function mentorship(User $mentor, ?User $mentee = null, string $status = 'active', ?CarbonImmutable $started = null): Mentorship
    {
        $mentee ??= $this->declared($this->user('youth'));

        return Mentorship::create(['mentor_id' => $mentor->id, 'mentee_id' => $mentee->id, 'status' => $status, 'started_at' => $started ?? now()]);
    }

    private function heldSession(Mentorship $m, string $status = 'completed', ?CarbonImmutable $starts = null): MentorshipSession
    {
        $starts ??= CarbonImmutable::now()->subDay();

        return MentorshipSession::forceCreate(['mentorship_id' => $m->id, 'kind' => 'one_to_one', 'organiser_id' => $m->mentor_id, 'title' => 'Mentoring session',
            'starts_at' => $starts, 'duration_minutes' => 60, 'ends_at' => $starts->addHour(), 'status' => $status]);
    }

    /** @param array<string, mixed> $extra */
    private function feedback(User $who, MentorshipSession $s, int $respectful = 4, array $extra = []): TestResponse
    {
        return $this->actingAsFresh($who)->postJson("/api/v1/mentorship/sessions/{$s->id}/feedback", $extra + [
            'useful' => 4, 'respectful' => $respectful, 'relevant' => 5, 'reliable' => 3, 'comment' => 'PRIVATE-FEEDBACK-COMMENT',
        ]);
    }

    private function tick(): void
    {
        $this->artisan('ytp:mentorship-monitoring')->assertSuccessful();
    }

    public function test_feedback_is_given_once_per_session_and_never_shown_to_the_person_written_about(): void
    {
        $mentor = $this->mentor();
        $m = $this->mentorship($mentor);
        $mentee = $m->mentee;
        $s = $this->heldSession($m);
        $upcoming = $this->heldSession($m, 'scheduled', CarbonImmutable::now()->addDays(3));

        $this->actingAsFresh($mentee)->getJson("/api/v1/mentorship/mentorships/{$m->id}/feedback")->assertOk()
            ->assertJsonCount(1, 'data.sessions')->assertJsonPath('data.sessions.0.id', $s->id)->assertJsonPath('data.end', false);
        $this->feedback($mentee, $s)->assertCreated();
        $this->feedback($mentee, $s)->assertStatus(409);
        $this->feedback($mentee, $upcoming)->assertStatus(422);
        $this->feedback($this->declared($this->user('youth')), $s)->assertNotFound();
        $this->feedback($mentee, $s, 9)->assertStatus(422);
        $this->actingAsFresh($mentee)->getJson("/api/v1/mentorship/mentorships/{$m->id}/feedback")->assertOk()->assertJsonCount(0, 'data.sessions');
        $row = MentorshipFeedback::firstOrFail();
        $this->assertSame([$mentee->id, $mentor->id, 'mentee', 'session'], [$row->author_id, $row->about_id, $row->author_role, $row->kind]);
        // Too late after 14 days.
        $old = $this->heldSession($m, 'completed', CarbonImmutable::now()->subDays(20));
        $this->feedback($mentor, $old)->assertStatus(422);

        // The mentor written about never reads the comment or scores anywhere.
        foreach (['/api/v1/mentorship/feedback-summary', "/api/v1/mentorship/mentorships/{$m->id}", "/api/v1/mentorship/mentorships/{$m->id}/feedback", '/api/v1/me/data-export'] as $url) {
            $this->assertStringNotContainsString('PRIVATE-FEEDBACK-COMMENT', (string) $this->actingAsFresh($mentor)->getJson($url)->getContent(), $url);
        }
        // The author's own download has it.
        $this->assertStringContainsString('PRIVATE-FEEDBACK-COMMENT', (string) $this->actingAsFresh($mentee)->getJson('/api/v1/me/data-export')->getContent());

        // Append-only.
        try {
            DB::transaction(fn () => DB::table('mentorship_feedback')->update(['useful' => 1]));
            $this->fail('Feedback was changed.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('cannot be changed', $e->getMessage());
        }
        $this->expectException(QueryException::class);
        DB::transaction(fn () => DB::table('mentorship_feedback')->delete());
    }

    public function test_end_feedback_and_the_mentor_summary_threshold(): void
    {
        $mentor = $this->mentor();
        // Four answers from two mentees: no summary.
        $answers = function (int $n, Mentorship $m) {
            for ($i = 0; $i < $n; $i++) {
                $this->feedback($m->mentee, $this->heldSession($m))->assertCreated();
            }
        };
        $a = $this->mentorship($mentor);
        $b = $this->mentorship($mentor);
        $answers(2, $a);
        $answers(2, $b);
        $this->actingAsFresh($mentor)->getJson('/api/v1/mentorship/feedback-summary')->assertOk()
            ->assertJsonPath('data.shown', false)->assertJsonPath('data.averages', null)->assertJsonPath('data.answers', null);
        // Five answers from three mentees: averages, no comments.
        $c = $this->mentorship($mentor);
        $answers(1, $c);
        $summary = $this->actingAsFresh($mentor)->getJson('/api/v1/mentorship/feedback-summary')->assertOk()
            ->assertJsonPath('data.shown', true)->assertJsonPath('data.answers', 5)->assertJsonPath('data.averages.useful', 4)
            ->assertJsonPath('data.averages.reliable', 3);
        $this->assertStringNotContainsString('PRIVATE-FEEDBACK-COMMENT', (string) $summary->getContent());
        // A mentee without the mentor role cannot read a summary.
        $this->actingAsFresh($a->mentee)->getJson('/api/v1/mentorship/feedback-summary')->assertForbidden();

        // End feedback: only once the mentorship has ended (completed or cancelled), within 30 days, once each.
        $end = ['useful' => 5, 'respectful' => 5, 'relevant' => 4, 'reliable' => 4, 'objectives_met' => 'partly'];
        $this->actingAsFresh($a->mentee)->postJson("/api/v1/mentorship/mentorships/{$a->id}/feedback", $end)->assertStatus(422);
        $a->forceFill(['status' => 'completed', 'ended_at' => now()])->save();
        $this->actingAsFresh($a->mentee)->getJson("/api/v1/mentorship/mentorships/{$a->id}/feedback")->assertOk()->assertJsonPath('data.end', true);
        $this->actingAsFresh($a->mentee)->postJson("/api/v1/mentorship/mentorships/{$a->id}/feedback", ['objectives_met' => 'maybe'] + $end)->assertStatus(422);
        $this->actingAsFresh($a->mentee)->postJson("/api/v1/mentorship/mentorships/{$a->id}/feedback", $end)->assertCreated();
        $this->actingAsFresh($a->mentee)->postJson("/api/v1/mentorship/mentorships/{$a->id}/feedback", $end)->assertStatus(409);
        $this->actingAsFresh($mentor)->postJson("/api/v1/mentorship/mentorships/{$a->id}/feedback", $end)->assertCreated();
        $this->travel(31)->days();
        $this->actingAsFresh($b->mentee)->getJson("/api/v1/mentorship/mentorships/{$a->id}/feedback")->assertNotFound();
        $b->forceFill(['status' => 'cancelled', 'ended_at' => now()->subDays(31)])->save();
        $this->actingAsFresh($b->mentee)->postJson("/api/v1/mentorship/mentorships/{$b->id}/feedback", $end)->assertStatus(422);
    }

    public function test_low_respectful_answers_from_two_people_open_one_automatic_report(): void
    {
        $mentor = $this->mentor();
        $a = $this->mentorship($mentor);
        $b = $this->mentorship($mentor);
        $this->feedback($a->mentee, $this->heldSession($a), 1)->assertCreated();
        $this->feedback($a->mentee, $this->heldSession($a), 2)->assertCreated();
        // One person, however often, never opens a report (T11).
        $this->assertSame(0, MentorshipReport::count());
        $this->feedback($b->mentee, $this->heldSession($b), 2)->assertCreated();
        $report = MentorshipReport::sole();
        $this->assertSame([true, 'repeated_concerns', $mentor->id, null, 'open'], [$report->automatic, $report->reason, $report->subject_id, $report->reporter_id, $report->status]);
        // Restricts nothing.
        $this->assertSame('active', $a->fresh()->status);
        $this->assertSame('published', MentorProfile::where('user_id', $mentor->id)->value('status'));
        // Only one open automatic report.
        $c = $this->mentorship($mentor);
        $this->feedback($c->mentee, $this->heldSession($c), 1)->assertCreated();
        $this->assertSame(1, MentorshipReport::count());
        // A staff safeguarding officer sees it in the queue.
        $this->actingAsFresh($this->user('mentorship_safeguarding_officer'))->getJson('/api/v1/admin/mentorship/safeguarding/reports')->assertOk()
            ->assertJsonPath('data.0.reason', 'repeated_concerns')->assertJsonPath('data.0.automatic', true);
    }

    public function test_check_ins_every_28_days_seen_only_by_monitoring_staff(): void
    {
        Notification::fake();
        $mentor = $this->mentor();
        $m = $this->mentorship($mentor, null, 'active', CarbonImmutable::now()->subDays(10));
        $paused = $this->mentorship($mentor, null, 'paused', CarbonImmutable::now()->subDays(40));
        $this->tick();
        $this->assertSame(0, MentorshipCheckin::count());
        $this->travel(18)->days();
        $this->tick();
        $checkin = MentorshipCheckin::sole();
        $this->assertSame($m->id, $checkin->mentorship_id);
        Notification::assertSentTo($m->mentee, OpportunityNotice::class, fn (OpportunityNotice $n) => $n->kind === 'mentorship_checkin');
        // Not again while one is open or within 28 days.
        $this->tick();
        $this->assertSame(1, MentorshipCheckin::count());

        $this->actingAsFresh($m->mentee)->getJson('/api/v1/mentorship/check-ins')->assertOk()->assertJsonPath('data.0.id', $checkin->id)
            ->assertJsonPath('data.0.mentor', $mentor->full_name);
        $this->actingAsFresh($mentor)->getJson('/api/v1/mentorship/check-ins')->assertOk()->assertJsonCount(0, 'data');
        $this->actingAsFresh($mentor)->postJson("/api/v1/mentorship/check-ins/{$checkin->id}", ['answer' => 'well'])->assertNotFound();
        $this->actingAsFresh($m->mentee)->postJson("/api/v1/mentorship/check-ins/{$checkin->id}", ['answer' => 'awful'])->assertStatus(422);
        $this->actingAsFresh($m->mentee)->postJson("/api/v1/mentorship/check-ins/{$checkin->id}", ['answer' => 'not_well', 'comment' => 'CHECKIN-COMMENT: missed sessions'])
            ->assertOk()->assertJsonPath('data.answered', true);
        $this->actingAsFresh($m->mentee)->postJson("/api/v1/mentorship/check-ins/{$checkin->id}", ['answer' => 'well'])->assertStatus(409);

        // The mentor never sees the answer; monitoring staff do.
        foreach (["/api/v1/mentorship/mentorships/{$m->id}", '/api/v1/mentorship/feedback-summary'] as $url) {
            $this->assertStringNotContainsString('CHECKIN-COMMENT', (string) $this->actingAsFresh($mentor)->getJson($url)->getContent());
        }
        $staff = $this->user('iaz_staff');
        $this->actingAsFresh($staff)->getJson('/api/v1/admin/mentorship/monitoring')->assertOk()
            ->assertJsonPath('data.counts.checkin_alerts', 1)->assertJsonPath('data.checkin_alerts.0.comment', 'CHECKIN-COMMENT: missed sessions');
        $this->actingAsFresh($this->user('youth'))->getJson('/api/v1/admin/mentorship/monitoring')->assertForbidden();
        $this->actingAsFresh($this->user('mentorship_safeguarding_officer'))->getJson('/api/v1/admin/mentorship/monitoring')->assertForbidden();

        // A follow-up sends the mentee a gentle message and clears the alert.
        $this->actingAsFresh($staff)->postJson("/api/v1/admin/mentorship/monitoring/check-ins/{$checkin->id}/follow-up", ['note' => 'Emailed the mentee.'])
            ->assertOk()->assertJsonPath('data.counts.checkin_alerts', 0);
        $this->actingAsFresh($staff)->postJson("/api/v1/admin/mentorship/monitoring/check-ins/{$checkin->id}/follow-up", ['note' => 'Again'])->assertStatus(422);
        Notification::assertSentTo($m->mentee, OpportunityNotice::class, fn (OpportunityNotice $n) => $n->kind === 'mentorship_checkin_follow_up');

        // The next one after 28 days; skipping closes it and shows nowhere; an unanswered one lapses after 14 days.
        $this->travel(29)->days();
        $this->tick();
        $next = MentorshipCheckin::whereNull('answered_at')->whereNull('closed_at')->sole();
        $this->actingAsFresh($m->mentee)->postJson("/api/v1/mentorship/check-ins/{$next->id}", ['answer' => null])->assertOk()->assertJsonPath('data.answered', false);
        $this->assertNotNull($next->fresh()->closed_at);
        $this->travel(29)->days();
        $this->tick();
        $third = MentorshipCheckin::whereNull('answered_at')->whereNull('closed_at')->sole();
        $this->travel(15)->days();
        $this->tick();
        $this->assertNotNull($third->fresh()->closed_at);
        $detail = $this->actingAsFresh($staff)->getJson("/api/v1/admin/mentorship/monitoring/mentorships/{$m->id}")->assertOk();
        $this->assertSame(['closed', 'closed', 'not_well'], array_slice(array_column($detail->json('data.checkins'), 'state'), 0, 3));
        $this->assertDatabaseHas('audit_logs', ['action' => 'mentorship.monitoring.viewed', 'actor_id' => $staff->id]);
        // Paused mentorships get none.
        $this->assertSame(0, MentorshipCheckin::where('mentorship_id', $paused->id)->count());
    }

    public function test_quiet_mentorships_are_nudged_flagged_and_cleared_by_activity(): void
    {
        Notification::fake();
        $mentor = $this->mentor();
        $m = $this->mentorship($mentor);
        $paused = $this->mentorship($mentor, null, 'paused');
        $this->travel(20)->days();
        $this->tick();
        Notification::assertNothingSentTo($m->mentee);
        $this->travel(1)->days();
        $this->tick();
        Notification::assertSentTo($m->mentee, OpportunityNotice::class, fn (OpportunityNotice $n) => $n->kind === 'mentorship_quiet');
        Notification::assertSentTo($mentor, OpportunityNotice::class, fn (OpportunityNotice $n) => $n->kind === 'mentorship_quiet');
        $this->assertNull(MentorshipInactivity::where('mentorship_id', $m->id)->value('flagged_at'));
        $this->tick();
        Notification::assertSentToTimes($m->mentee, OpportunityNotice::class, 1);

        $this->travel(24)->days();
        $this->tick();
        $row = MentorshipInactivity::where('mentorship_id', $m->id)->sole();
        $this->assertSame('ytp', $row->flagged_to);
        $staff = $this->user('iaz_staff');
        $this->actingAsFresh($staff)->getJson('/api/v1/admin/mentorship/monitoring')->assertOk()
            ->assertJsonPath('data.counts.flagged', 1)->assertJsonPath('data.flagged.0.id', $m->id)
            ->assertJsonPath('data.flagged.0.mentee', $m->mentee->full_name);
        $this->assertSame(0, MentorshipInactivity::where('mentorship_id', $paused->id)->count());

        // A message clears the nudge and the flag.
        $this->actingAsFresh($mentor)->postJson("/api/v1/mentorship/mentorships/{$m->id}/messages", ['body' => 'Shall we meet online next week?'])->assertCreated();
        $this->travel(1)->minutes();
        $this->tick();
        $row->refresh();
        $this->assertNull($row->flagged_at);
        $this->assertNull($row->nudged_at);
        $this->assertNotNull($row->cleared_at);
        // Ending removes the row.
        $m->forceFill(['status' => 'completed', 'ended_at' => now()])->save();
        $this->tick();
        $this->assertSame(0, MentorshipInactivity::count());
    }

    public function test_monitoring_reads_states_and_counts_only(): void
    {
        $mentor = $this->mentor();
        $m = $this->mentorship($mentor);
        $s = $this->heldSession($m);
        $this->feedback($m->mentee, $s, 2)->assertCreated();
        $this->actingAsFresh($mentor)->postJson("/api/v1/mentorship/mentorships/{$m->id}/messages", ['body' => 'SECRET-MESSAGE'])->assertCreated();
        $this->actingAsFresh($mentor)->postJson('/api/v1/mentorship/private-notes', ['mentorship_id' => $m->id, 'body' => 'SECRET-NOTE'])->assertCreated();
        $this->mentorship($mentor, null, 'completed', CarbonImmutable::now()->subDays(10))->forceFill(['ended_at' => now()])->save();
        $staff = $this->user('iaz_staff');

        $queries = [];
        DB::listen(function ($q) use (&$queries) {
            $queries[] = mb_strtolower($q->sql);
        });
        $overview = $this->actingAsFresh($staff)->getJson('/api/v1/admin/mentorship/monitoring')->assertOk()
            ->assertJsonPath('data.counts.active', 1)->assertJsonPath('data.counts.ended', 1)->assertJsonPath('data.counts.early_endings', 1)
            ->assertJsonPath('data.counts.low_respectful', 1);
        $detail = $this->actingAsFresh($staff)->getJson("/api/v1/admin/mentorship/monitoring/mentorships/{$m->id}")->assertOk()
            ->assertJsonPath('data.sessions.completed', 1)->assertJsonPath('data.feedback_answers', 1);
        foreach ([$overview->getContent(), $detail->getContent()] as $content) {
            foreach (['SECRET', 'PRIVATE-FEEDBACK-COMMENT'] as $text) {
                $this->assertStringNotContainsString($text, (string) $content);
            }
        }
        foreach ($queries as $sql) {
            if (str_contains($sql, 'personal_access_tokens') || str_contains($sql, 'audit_logs') || str_contains($sql, '"sessions"')) {
                continue;
            }
            foreach (self::NEVER_READ as $forbidden) {
                $this->assertStringNotContainsString($forbidden, $sql, $sql);
            }
            $this->assertFalse(str_contains($sql, 'mentorship_feedback') && str_contains($sql, 'select *'), $sql);
        }
        $this->assertNotEmpty($queries);
    }

    public function test_settings_are_validated_audited_and_used(): void
    {
        $admin = $this->user('iaz_admin');
        $this->actingAsFresh($admin)->getJson('/api/v1/admin/mentorship/settings')->assertOk()
            ->assertJsonPath('data.nudge_days', 21)->assertJsonPath('data.flag_days', 45)->assertJsonPath('data.checkin_days', 28);
        $this->actingAsFresh($admin)->putJson('/api/v1/admin/mentorship/settings', ['nudge_days' => 30, 'flag_days' => 30, 'checkin_days' => 28])
            ->assertStatus(422)->assertJsonValidationErrors('flag_days');
        $this->actingAsFresh($admin)->putJson('/api/v1/admin/mentorship/settings', ['nudge_days' => 6, 'flag_days' => 45, 'checkin_days' => 28])
            ->assertStatus(422)->assertJsonValidationErrors('nudge_days');
        $this->actingAsFresh($admin)->putJson('/api/v1/admin/mentorship/settings', ['nudge_days' => 7, 'flag_days' => 14, 'checkin_days' => 91])
            ->assertStatus(422)->assertJsonValidationErrors('checkin_days');
        $this->actingAsFresh($admin)->putJson('/api/v1/admin/mentorship/settings', ['nudge_days' => 7, 'flag_days' => 14, 'checkin_days' => 14])
            ->assertOk()->assertJsonPath('data.nudge_days', 7);
        $this->assertDatabaseHas('audit_logs', ['action' => 'mentorship.settings.updated', 'actor_id' => $admin->id]);
        $this->assertSame(7, MentorshipSetting::get('nudge_days'));
        $this->actingAsFresh($this->user('iaz_staff'))->putJson('/api/v1/admin/mentorship/settings', ['nudge_days' => 8, 'flag_days' => 20, 'checkin_days' => 20])->assertForbidden();

        // The new thresholds are used by the daily round.
        Notification::fake();
        $m = $this->mentorship($this->mentor());
        $this->travel(7)->days();
        $this->tick();
        Notification::assertSentTo($m->mentee, OpportunityNotice::class, fn (OpportunityNotice $n) => $n->kind === 'mentorship_quiet');
        $this->travel(7)->days();
        $this->tick();
        $this->assertNotNull(MentorshipInactivity::where('mentorship_id', $m->id)->value('flagged_at'));
        $this->assertSame(1, MentorshipCheckin::count());
    }

    public function test_roles_and_deletion(): void
    {
        foreach (['iaz_staff', 'iaz_admin', 'super_admin'] as $role) {
            $this->assertTrue($this->user($role)->hasPermission('mentorship.monitor'), $role);
        }
        foreach (['mentorship_safeguarding_officer', 'youth', 'mentor', 'employer'] as $role) {
            $this->assertFalse($this->user($role)->hasPermission('mentorship.monitor'), $role);
        }

        // Deleting the mentee: their check-ins go; feedback stays without their name.
        $mentor = $this->mentor();
        $m = $this->mentorship($mentor, null, 'active', CarbonImmutable::now()->subDays(30));
        $this->feedback($m->mentee, $this->heldSession($m))->assertCreated();
        $this->feedback($mentor, $this->heldSession($m))->assertCreated();
        $this->tick();
        $this->assertSame(1, MentorshipCheckin::count());
        app(AccountDeletionService::class)->delete($m->mentee->fresh());
        $this->assertSame(0, MentorshipCheckin::count());
        $this->assertSame(2, MentorshipFeedback::count());
        $this->assertSame(1, MentorshipFeedback::whereNull('author_id')->count());
        $this->assertSame(1, MentorshipFeedback::whereNull('about_id')->count());
    }
}
