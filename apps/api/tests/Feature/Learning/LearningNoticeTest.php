<?php

namespace Tests\Feature\Learning;

use App\Models\User;
use App\Modules\Learning\Models\LearningCertificate as Certificate;
use App\Modules\Learning\Models\LearningEnrolment;
use App\Modules\Learning\Models\LearningNoticePreference;
use App\Modules\Opportunities\Notifications\OpportunityNotice;
use Illuminate\Support\Facades\Notification;
use Tests\Feature\Documents\DocumentsTestCase;

/** M8.10 (M8_10_PLAN, D-262, N1 to N5): learning notices, the learning list and "Emails about learning". */
class LearningNoticeTest extends DocumentsTestCase
{
    use PublishesCourses;

    private User $learner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->makeTrainer();
        $this->learner = $this->user('youth');
        $this->learner->forceFill(['first_name' => 'Chanda', 'last_name' => 'Mwale'])->save();
    }

    /** @return list<string> the channels a kind was sent on to a person (one notice of that kind expected) */
    private function channels(User $to, string $kind): array
    {
        $found = [];
        Notification::assertSentTo($to, OpportunityNotice::class, function (OpportunityNotice $n, array $channels) use ($kind, &$found) {
            if ($n->kind === $kind) {
                $found[] = $channels;

                return true;
            }

            return false;
        });
        $this->assertCount(1, $found, "one {$kind} notice");
        sort($found[0]);

        return $found[0];
    }

    private function finish(string $enrolment, ?User $who = null): void
    {
        $who ??= $this->learner;
        foreach ($this->itemsOf($enrolment, $who) as $item) {
            if ($item['required']) {
                $this->actingAsFresh($who)->postJson("/api/v1/learning/enrolments/{$enrolment}/items/{$item['id']}/complete")->assertOk();
            }
        }
    }

    public function test_learners_are_told_what_matters_and_small_actions_stay_in_the_list(): void
    {
        Notification::fake();
        [, $slug] = $this->publishCourse();
        $enrolment = $this->enrolIn($slug, $this->learner);
        $this->assertSame(['database'], $this->channels($this->learner, 'learning_enrolled'));
        $this->finish($enrolment);
        $this->assertSame(['database', 'mail'], $this->channels($this->learner, 'learning_completed'));
        $this->actingAsFresh($this->learner)->postJson("/api/v1/learning/enrolments/{$enrolment}/certificate", ['name' => 'Chanda Mwale'])->assertCreated();
        $this->assertSame(['database', 'mail'], $this->channels($this->learner, 'learning_certificate_issued'));

        // Trainers' review decisions now reach their learning list as well as their email (N1, N4).
        Notification::assertSentTo($this->trainer, OpportunityNotice::class, fn (OpportunityNotice $n, array $c) => $n->kind === 'learning_course_approved'
            && $n->workspace === 'learning' && in_array('database', $c, true) && in_array('mail', $c, true));
    }

    public function test_quiz_results_stay_in_the_list(): void
    {
        Notification::fake();
        [, $slug] = $this->publishCourse(issues: 'certificate', quiz: true);
        $enrolment = $this->enrolIn($slug, $this->learner);
        $quiz = collect($this->itemsOf($enrolment, $this->learner))->firstWhere('kind', 'quiz');
        $attempt = $this->actingAsFresh($this->learner)->postJson("/api/v1/learning/enrolments/{$enrolment}/items/{$quiz['id']}/attempts")->assertCreated()->json('data');
        $this->actingAsFresh($this->learner)->postJson("/api/v1/learning/enrolments/{$enrolment}/attempts/{$attempt['id']}/submit")->assertOk();
        $this->assertSame(['database'], $this->channels($this->learner, 'learning_quiz_result'));
    }

    public function test_email_choices_turn_off_a_group_but_never_the_list_or_the_always_emailed(): void
    {
        $prefs = $this->actingAsFresh($this->learner)->getJson('/api/v1/learning/notice-preferences')->assertOk();
        $this->assertSame(['courses', 'progress', 'cohorts', 'providing'], array_column($prefs->json('data.groups'), 'group'));
        $this->assertSame([true, true, true, true], array_column($prefs->json('data.groups'), 'email'));
        $this->actingAsFresh($this->learner)->putJson('/api/v1/learning/notice-preferences', ['email' => ['progress' => false, 'nonsense' => false]])->assertOk()
            ->assertJsonPath('data.groups.1.email', false)->assertJsonPath('data.groups.0.email', true);
        $this->actingAsFresh($this->learner)->putJson('/api/v1/learning/notice-preferences', ['email' => ['courses' => 'maybe']])->assertJsonValidationErrors('email.courses');

        Notification::fake();
        [, $slug] = $this->publishCourse();
        $enrolment = $this->enrolIn($slug, $this->learner);
        $this->finish($enrolment);
        $this->assertSame(['database'], $this->channels($this->learner, 'learning_completed'));
        $certificate = $this->actingAsFresh($this->learner)->postJson("/api/v1/learning/enrolments/{$enrolment}/certificate", ['name' => 'Chanda Mwale'])->assertCreated()->json('data.id');
        $this->assertSame(['database'], $this->channels($this->learner, 'learning_certificate_issued'));

        // A revocation is always emailed (N3).
        $admin = $this->user('iaz_admin');
        $this->actingAsFresh($admin)->postJson("/api/v1/admin/learning/certificates/{$certificate}/revoke", ['reason' => 'Issued against the wrong enrolment.'])->assertOk();
        $this->assertSame(['database', 'mail'], $this->channels($this->learner, 'learning_certificate_revoked'));
        $this->assertSame(LearningNoticePreference::GROUPS, array_keys(LearningNoticePreference::LABELS));
        $this->assertSame('progress', LearningNoticePreference::groupOf('learning_certificate_issued'));
        $this->assertSame('providing', LearningNoticePreference::groupOf('learning_course_changes_requested'));
        $this->assertSame('courses', LearningNoticePreference::groupOf('learning_course_paused'));
    }

    public function test_the_learning_list_and_unread_counts(): void
    {
        [, $slug] = $this->publishCourse();
        $enrolment = $this->enrolIn($slug, $this->learner);
        $this->finish($enrolment);
        $list = $this->actingAsFresh($this->learner)->getJson('/api/v1/me/notifications?workspace=learning')->assertOk();
        $this->assertSame(['learning_completed', 'learning_enrolled'], array_column($list->json('data'), 'kind'));
        $this->assertSame("/app/learning/my/{$enrolment}", $list->json('data.0.link'));
        $this->actingAsFresh($this->learner)->getJson('/api/v1/me/notifications/unread')->assertOk()->assertJsonPath('data.learning', 2);
        // Nobody else's list holds them.
        $this->actingAsFresh($this->user('youth'))->getJson('/api/v1/me/notifications?workspace=learning')->assertOk()->assertJsonCount(0, 'data');
        $this->actingAsFresh($this->learner)->postJson('/api/v1/me/notifications/read-all', ['workspace' => 'learning'])->assertOk()->assertJsonPath('data.marked', 2);
    }

    public function test_a_new_version_reaches_learners_on_older_versions_only(): void
    {
        Notification::fake();
        [$course, $slug] = $this->publishCourse();
        $this->enrolIn($slug, $this->learner);
        $finished = $this->user('youth');
        $this->finish($this->enrolIn($slug, $finished), $finished);
        $this->actingAsFresh($this->trainer)->postJson($this->courseUrl($course, '/versions'))->assertCreated();
        $this->submitAndApprove($course);
        $this->assertSame(['database', 'mail'], $this->channels($this->learner, 'learning_new_version'));
        // A finished learner is not told; nor is a new learner of the new version.
        Notification::assertNotSentTo($finished, OpportunityNotice::class, fn (OpportunityNotice $n) => $n->kind === 'learning_new_version');
    }

    public function test_access_ending_is_told_once_seven_days_before(): void
    {
        [, $slug] = $this->publishCourse();
        $enrolment = $this->enrolIn($slug, $this->learner);
        $later = $this->enrolIn($this->publishCourse('Market pricing')[1], $this->learner);
        LearningEnrolment::whereKey($enrolment)->update(['access_ends_at' => now()->addDays(5)]);
        LearningEnrolment::whereKey($later)->update(['access_ends_at' => now()->addDays(20)]);
        $this->artisan('ytp:learning-expire-enrolments')->expectsOutputToContain('Access reminders sent: 1')->assertSuccessful();
        $this->artisan('ytp:learning-expire-enrolments')->expectsOutputToContain('Access reminders sent: 0')->assertSuccessful();
        $kinds = $this->learner->notifications()->get()->pluck('data.kind')->all();
        $this->assertSame(1, count(array_keys($kinds, 'learning_access_ending', true)));
        // A new end date is a new reminder.
        LearningEnrolment::whereKey($enrolment)->update(['access_ends_at' => now()->addDays(6)]);
        $this->artisan('ytp:learning-expire-enrolments')->expectsOutputToContain('Access reminders sent: 1')->assertSuccessful();
    }

    public function test_certificate_reissue_and_appeal_outcomes_are_told(): void
    {
        Notification::fake();
        [, $slug] = $this->publishCourse();
        $enrolment = $this->enrolIn($slug, $this->learner);
        $this->finish($enrolment);
        $certificate = $this->actingAsFresh($this->learner)->postJson("/api/v1/learning/enrolments/{$enrolment}/certificate", ['name' => 'Chanda Mwale'])->assertCreated()->json('data.id');
        [$first, $second] = [$this->user('iaz_admin'), $this->user('iaz_admin')];
        $this->actingAsFresh($first)->postJson("/api/v1/admin/learning/certificates/{$certificate}/reissue", ['name' => 'Chanda Mwale-Banda', 'reason' => 'The holder asked for their middle initial.'])->assertOk();
        $this->assertSame(['database', 'mail'], $this->channels($this->learner, 'learning_certificate_reissued'));
        $new = Certificate::where('status', Certificate::VALID)->value('id');
        $this->actingAsFresh($first)->postJson("/api/v1/admin/learning/certificates/{$new}/revoke", ['reason' => 'Issued against the wrong enrolment.'])->assertOk();
        $this->actingAsFresh($this->learner)->postJson("/api/v1/learning/certificates/{$new}/appeal", ['text' => 'This was my own enrolment, please check again.'])->assertOk();
        $this->actingAsFresh($second)->postJson("/api/v1/admin/learning/certificates/{$new}/appeal", ['outcome' => 'restored', 'reason' => 'The enrolment was the holder\'s own.'])->assertOk();
        $this->assertSame(['database', 'mail'], $this->channels($this->learner, 'learning_certificate_appeal_decided'));
    }
}
