<?php

namespace Tests\Feature\Learning;

use App\Models\User;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Identity\Services\AccountDeletionService;
use App\Modules\Learning\Models\LearningAppeal;
use App\Modules\Learning\Models\LearningCourse;
use App\Modules\Learning\Models\LearningCourseVersion;
use App\Modules\Learning\Models\LearningEnrolment;
use App\Modules\Learning\Models\LearningHiddenItem;
use App\Modules\Learning\Models\LearningItem;
use App\Modules\Learning\Models\LearningModerationAction;
use App\Modules\Learning\Models\LearningProvider;
use App\Modules\Learning\Models\LearningReport;
use App\Modules\Learning\Services\LearningExport;
use App\Modules\Opportunities\Notifications\OpportunityNotice;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Documents\DocumentsTestCase;

/** M8.10 (M8_10_PLAN, D-262, N6 to N16): reports, moderation, appeals, the staff dashboard and their records. */
class LearningModerationTest extends DocumentsTestCase
{
    use PublishesCourses;

    private const MOD = '/api/v1/admin/learning/moderation';

    private User $learner;

    private User $moderator;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->makeTrainer();
        $this->learner = $this->user('youth');
        $this->moderator = $this->user('iaz_admin');
    }

    private function report(User $who, string $type, string $id, string $reason = 'harmful', ?string $details = null): TestResponse
    {
        $this->resetRateLimits();

        return $this->actingAsFresh($who)->postJson('/api/v1/learning/reports', array_filter(['target_type' => $type, 'target_id' => $id, 'reason' => $reason, 'details' => $details]));
    }

    private function act(User $who, string $action, string $target, string $reason = 'It breaks the YTP content rules.', ?string $report = null): TestResponse
    {
        $this->resetRateLimits();

        return $this->actingAsFresh($who)->postJson(self::MOD.'/actions', array_filter(['action' => $action, 'target_id' => $target, 'reason' => $reason, 'report_id' => $report]));
    }

    /** @return array{0: string, 1: string, 2: string, 3: array<string, mixed>} [course, slug, enrolment, the link item] */
    private function enrolled(): array
    {
        [$course, $slug] = $this->publishCourse();
        $enrolment = $this->enrolIn($slug, $this->learner);
        $link = collect($this->itemsOf($enrolment, $this->learner))->firstWhere('kind', 'link');

        return [$course, $slug, $enrolment, $link];
    }

    private function sentToTrainer(string $kind): int
    {
        return Notification::sent($this->trainer, OpportunityNotice::class)->filter(fn (OpportunityNotice $n) => $n->kind === $kind)->count();
    }

    public function test_people_report_only_what_they_can_see(): void
    {
        [$course, , , $link] = $this->enrolled();
        $stranger = $this->user('youth');
        // A listed course and an approved provider: anyone signed in.
        $this->report($stranger, 'course', $course)->assertCreated()->assertJsonPath('data.status', 'open');
        $this->report($stranger, 'provider', $this->providerId(), 'misleading', 'Claims to be accredited by TEVETA.')->assertCreated();
        // An item: only learners of that version; anything unknown is 404, the same as hidden.
        $this->report($stranger, 'item', $link['id'])->assertNotFound();
        $this->report($stranger, 'item', '01a27f00-0000-7000-8000-00000000000a')->assertNotFound();
        $this->report($this->learner, 'item', $link['id'], 'copyright')->assertJsonValidationErrors('details');
        $this->report($this->learner, 'item', $link['id'], 'copyright', 'The guide is my own published work, copied without asking.')->assertCreated();
        // A draft course nobody may see yet.
        $draft = $this->actingAsFresh($this->trainer)->postJson(self::AUTHORING.'/courses', ['provider_id' => $this->providerId(), 'title' => 'Hidden draft course'])->json('data.id');
        $this->report($stranger, 'course', $draft)->assertNotFound();
        // Never one's own course; one open report per person and target.
        $this->report($this->trainer, 'course', $course)->assertJsonValidationErrors('report');
        $this->report($stranger, 'course', $course)->assertJsonValidationErrors('report');
        $this->report($stranger, 'course', $course, 'nonsense')->assertJsonValidationErrors('reason');

        $this->assertSame(3, LearningReport::count());
        $this->assertSame($course, LearningReport::where('target_type', 'item')->value('course_id'));
        // The audit entry names the reporter but never carries the details.
        $this->assertStringNotContainsString('TEVETA', AuditLog::where('action', 'learning.report.created')->get()->toJson());
        // The provider is told nothing about reports.
        $this->assertSame(0, Notification::sent($this->trainer, OpportunityNotice::class)->filter(fn ($n) => str_contains($n->kind, 'report'))->count());
    }

    public function test_ten_reports_a_day(): void
    {
        [$course] = $this->publishCourse();
        // Ten reports in the last day (about other targets), then one more through the route.
        foreach (range(1, 10) as $n) {
            LearningReport::create(['reporter_id' => $this->learner->id, 'target_type' => 'provider', 'target_id' => (string) Str::uuid(),
                'reason' => 'spam', 'status' => 'open']);
        }
        $this->report($this->learner, 'course', $course, 'spam')->assertJsonValidationErrors('report')
            ->assertJsonPath('errors.report.0', 'You have sent 10 reports in the last day. Try again tomorrow.');
        LearningReport::query()->update(['created_at' => now()->subDays(2)]);
        $this->report($this->learner, 'course', $course, 'spam')->assertCreated();
    }

    public function test_hiding_an_item_withholds_it_but_never_stops_a_learner_finishing(): void
    {
        [$course, , $enrolment, $link] = $this->enrolled();
        $report = $this->report($this->learner, 'item', $link['id'], 'copyright', 'Copied from my own guide.')->json('data.id');

        $queue = $this->actingAsFresh($this->moderator)->getJson(self::MOD.'/reports')->assertOk()->json('data');
        $this->assertSame([$report], array_column($queue, 'id'));
        $this->assertArrayNotHasKey('reporter', $queue[0]);
        $shown = $this->actingAsFresh($this->moderator)->getJson(self::MOD."/reports/{$report}")->assertOk()->json('data');
        $this->assertSame('https://www.zra.org.zm/small-business', $shown['target']['url']);
        $this->assertSame(['hide_item', 'unpublish_course', 'suspend_course', 'warn_provider', 'suspend_provider'], $shown['actions']);
        $this->assertStringNotContainsString($this->learner->email, json_encode($shown));

        $this->act($this->moderator, 'hide_item', $link['id'], '   ')->assertUnprocessable();
        $this->act($this->moderator, 'hide_item', $link['id'], 'Material copied without permission.', $report)->assertCreated();
        $this->act($this->moderator, 'hide_item', $link['id'])->assertStatus(409);
        $this->assertSame('actioned', LearningReport::findOrFail($report)->status);

        // The learner sees only that YTP hid it, and can still mark it done and finish.
        $item = collect($this->itemsOf($enrolment, $this->learner))->firstWhere('id', $link['id']);
        $this->assertTrue($item['hidden_by_ytp']);
        $this->assertNull($item['url']);
        $this->assertNull($item['summary']);
        $this->actingAsFresh($this->learner)->postJson("/api/v1/learning/enrolments/{$enrolment}/items/{$link['id']}/complete")->assertOk();
        // The author sees the marker; a new version carries it as "hidden earlier".
        $authorItems = collect($this->actingAsFresh($this->trainer)->getJson($this->courseUrl($course))->json('data.modules.0.lessons.0.items'));
        $this->assertTrue($authorItems->firstWhere('id', $link['id'])['hidden_by_ytp']);
        $this->actingAsFresh($this->trainer)->postJson($this->courseUrl($course, '/versions'))->assertCreated();
        $copied = collect($this->actingAsFresh($this->trainer)->getJson($this->courseUrl($course))->json('data.modules.0.lessons.0.items'))->firstWhere('kind', 'link');
        $this->assertFalse($copied['hidden_by_ytp']);
        $this->assertSame(1, $copied['hidden_earlier_in']);

        // The trainer is told, with the reason, and that they may appeal; always emailed.
        Notification::assertSentTo($this->trainer, OpportunityNotice::class, fn (OpportunityNotice $n, array $c) => $n->kind === 'learning_moderation'
            && in_array('mail', $c, true) && str_contains(implode(' ', $n->lines), 'Material copied without permission.') && str_contains(implode(' ', $n->lines), 'ask once for a review')
            && ! str_contains(implode(' ', $n->lines), $this->learner->first_name));
    }

    public function test_quizzes_are_not_hidden_on_their_own(): void
    {
        [, $slug] = $this->publishCourse('Quiz course', 'certificate', true);
        $quiz = LearningItem::where('kind', 'quiz')->value('id');
        $this->act($this->moderator, 'hide_item', $quiz)->assertUnprocessable()->assertJsonPath('message', 'A quiz can\'t be hidden on its own. Suspend the course instead.');
        $this->assertDatabaseRefuses(fn () => LearningHiddenItem::create(['item_id' => $quiz, 'action_id' => LearningModerationAction::create([
            'target_type' => 'item', 'target_id' => $quiz, 'action' => 'hide_item', 'reason' => 'Direct write.',
        ])->id, 'reason' => 'Direct write.', 'hidden_at' => now()]));
        $this->assertNotEmpty($slug);
    }

    public function test_unpublishing_stops_new_learners_and_only_moderation_brings_that_version_back(): void
    {
        [$course, $slug, $enrolment, $link] = $this->enrolled();
        $this->act($this->moderator, 'unpublish_course', $course, 'Misleading claims of accreditation.')->assertCreated();
        $this->actingAsFresh($this->user('youth'))->postJson("/api/v1/learning/courses/{$slug}/enrol")->assertNotFound();
        // Enrolled learners carry on.
        $this->actingAsFresh($this->learner)->postJson("/api/v1/learning/enrolments/{$enrolment}/items/{$link['id']}/complete")->assertOk();
        // The author can't republish it; a moderator can.
        $this->actingAsFresh($this->trainer)->postJson($this->courseUrl($course, '/republish'))->assertStatus(409)
            ->assertJsonPath('message', 'YTP unpublished this version. Start a new version and send it for review instead.');
        $this->act($this->moderator, 'republish_course', $course, 'The claim was removed from the provider page.')->assertCreated();
        $this->assertSame('published', LearningCourseVersion::where('course_id', $course)->value('status'));
        $reversal = LearningModerationAction::where('action', 'republish_course')->firstOrFail();
        $this->assertSame(LearningModerationAction::where('action', 'unpublish_course')->value('id'), $reversal->reverses_id);
    }

    public function test_suspending_a_course_pauses_its_learners_and_freezes_it(): void
    {
        [$course, $slug, $enrolment, $link] = $this->enrolled();
        $this->act($this->moderator, 'suspend_course', $course)->assertCreated();
        $this->assertSame('suspended', LearningCourse::findOrFail($course)->status);
        $this->getJson("/api/v1/public/learning/courses/{$slug}")->assertNotFound();
        $this->actingAsFresh($this->learner)->postJson("/api/v1/learning/enrolments/{$enrolment}/items/{$link['id']}/complete")->assertStatus(409);
        Notification::assertSentTo($this->learner, OpportunityNotice::class, fn (OpportunityNotice $n, array $c) => $n->kind === 'learning_course_paused' && in_array('mail', $c, true));
        // The author can't change it or send a new version.
        $this->actingAsFresh($this->trainer)->postJson($this->courseUrl($course, '/versions'))->assertForbidden()
            ->assertJsonPath('message', 'YTP suspended this course while it is checked, so it can\'t be changed for now.');
        $this->act($this->moderator, 'reinstate_course', $course, 'Checked; the course is fine.')->assertCreated();
        $this->actingAsFresh($this->learner)->postJson("/api/v1/learning/enrolments/{$enrolment}/items/{$link['id']}/complete")->assertOk();
        Notification::assertSentTo($this->learner, OpportunityNotice::class, fn (OpportunityNotice $n) => $n->kind === 'learning_course_resumed');
    }

    public function test_suspending_a_provider_goes_through_the_provider_record_with_one_notice(): void
    {
        [$course, , $enrolment, $link] = $this->enrolled();
        $this->act($this->moderator, 'warn_provider', $this->providerId(), 'Please keep claims about jobs accurate.')->assertCreated();
        $this->act($this->moderator, 'suspend_provider', $this->providerId(), 'Repeated misleading claims.')->assertCreated();
        $this->assertSame('suspended', LearningProvider::findOrFail($this->providerId())->status);
        $this->assertSame('Repeated misleading claims.', LearningProvider::findOrFail($this->providerId())->reason);
        $this->actingAsFresh($this->learner)->postJson("/api/v1/learning/enrolments/{$enrolment}/items/{$link['id']}/complete")->assertStatus(409);
        // One moderation notice per action, and no second "provider suspended" notice.
        $this->assertSame(2, $this->sentToTrainer('learning_moderation'));
        $this->assertSame(0, $this->sentToTrainer('learning_provider_suspended'));
        Notification::assertSentTo($this->learner, OpportunityNotice::class, fn (OpportunityNotice $n) => $n->kind === 'learning_course_paused');
        $notices = $this->actingAsFresh($this->trainer)->getJson('/api/v1/learning/moderation')->assertOk()->json('data');
        $this->assertSame(['suspend_provider', 'warn_provider'], array_column($notices, 'action'));
        $this->assertSame([true, false], array_column($notices, 'can_appeal'));
        $this->assertNotEmpty($course);
    }

    public function test_one_appeal_decided_by_a_different_moderator(): void
    {
        [, , , $link] = $this->enrolled();
        $action = $this->act($this->moderator, 'hide_item', $link['id'], 'Looks copied.')->json('data.id');
        $warning = $this->act($this->moderator, 'warn_provider', $this->providerId())->json('data.id');
        $this->actingAsFresh($this->learner)->postJson("/api/v1/learning/moderation/{$action}/appeal", ['message' => 'Not mine to appeal.'])->assertNotFound();
        $this->actingAsFresh($this->trainer)->postJson("/api/v1/learning/moderation/{$warning}/appeal", ['message' => 'I disagree.'])->assertStatus(409);
        $appeal = $this->actingAsFresh($this->trainer)->postJson("/api/v1/learning/moderation/{$action}/appeal", ['message' => 'The ZRA guide is public and linked, not copied.'])
            ->assertCreated()->json('data.id');
        $this->actingAsFresh($this->trainer)->postJson("/api/v1/learning/moderation/{$action}/appeal", ['message' => 'Again.'])->assertStatus(409);

        $lists = $this->actingAsFresh($this->moderator)->getJson(self::MOD.'/lists')->assertOk()->json('data');
        $this->assertFalse($lists['appeals'][0]['can_decide']);
        $this->actingAsFresh($this->moderator)->postJson(self::MOD."/appeals/{$appeal}/decide", ['decision' => 'overturned', 'reason' => 'Fine.'])->assertForbidden();
        $second = $this->user('iaz_admin');
        $this->actingAsFresh($second)->postJson(self::MOD."/appeals/{$appeal}/decide", ['decision' => 'overturned', 'reason' => 'It is a link to a public page.'])
            ->assertOk()->assertJsonPath('data.status', 'overturned');
        $this->actingAsFresh($second)->postJson(self::MOD."/appeals/{$appeal}/decide", ['decision' => 'upheld', 'reason' => 'Changed my mind.'])->assertStatus(409);
        $this->assertSame(0, LearningHiddenItem::count());
        $this->assertSame($action, LearningModerationAction::where('action', 'restore_item')->value('reverses_id'));
        $this->assertSame(1, $this->sentToTrainer('learning_appeal_decided'));
        // A decided appeal never changes.
        $this->assertDatabaseRefuses(fn () => LearningAppeal::whereKey($appeal)->update(['status' => 'upheld']));
    }

    public function test_moderators_never_act_on_their_own_provider(): void
    {
        $this->makeTrainer('iaz_admin');
        [$course] = $this->publishCourse('Own course');
        $report = $this->report($this->learner, 'course', $course)->assertCreated()->json('data.id');
        $queue = $this->actingAsFresh($this->trainer)->getJson(self::MOD.'/reports')->assertOk()->json('data');
        $this->assertTrue($queue[0]['own']);
        $this->act($this->trainer, 'suspend_course', $course)->assertForbidden();
        $this->actingAsFresh($this->trainer)->postJson(self::MOD."/reports/{$report}/dismiss")->assertForbidden();
        $this->actingAsFresh($this->moderator)->postJson(self::MOD."/reports/{$report}/dismiss")->assertOk()->assertJsonPath('data.status', 'dismissed');
        $this->actingAsFresh($this->moderator)->postJson(self::MOD."/reports/{$report}/dismiss")->assertStatus(409);
        // Only `learning.moderate` reaches the queue.
        foreach ([$this->learner, $this->reviewer, $this->user('iaz_staff')] as $other) {
            $this->actingAsFresh($other)->getJson(self::MOD.'/reports')->assertForbidden();
        }
    }

    public function test_the_staff_dashboard_shows_counts_only_with_small_numbers_suppressed(): void
    {
        [, $slug] = $this->publishCourse();
        foreach (range(1, 6) as $n) {
            $this->enrolIn($slug, $this->user('youth'));
        }
        $this->enrolIn($this->publishCourse('Market pricing')[1], $this->learner);
        $this->report($this->learner, 'provider', $this->providerId())->assertCreated();
        $staff = $this->user('iaz_staff');
        $data = $this->actingAsFresh($staff)->getJson('/api/v1/admin/learning/dashboard')->assertOk()->json('data');
        $this->assertSame(2, $data['courses']['versions']['published']);
        $this->assertSame(2, $data['courses']['listed']);
        $this->assertSame(0, $data['reviews']['waiting']);
        $this->assertFalse($data['reviews']['can_open']);
        $this->assertSame(1, $data['providers']['approved']);
        $this->assertSame(1, $data['safety']['open_reports']);
        $this->assertFalse($data['safety']['can_open']);
        $this->assertSame(7, $data['learners']['enrolments']['active']);
        $this->assertSame(0, $data['learners']['enrolments']['completed']);
        $this->assertSame(7, $data['learners']['last_30_days']['enrolled']);
        LearningEnrolment::query()->limit(3)->get()->each(fn ($e) => $e->forceFill(['status' => 'withdrawn', 'withdrawn_at' => now()])->save());
        $data = $this->actingAsFresh($staff)->getJson('/api/v1/admin/learning/dashboard')->json('data');
        $this->assertSame('fewer than 5', $data['learners']['enrolments']['active']);
        $this->assertSame('fewer than 5', $data['learners']['enrolments']['withdrawn']);
        $this->assertSame(7, $data['learners']['enrolments']['total']);
        $this->assertStringNotContainsString($this->learner->first_name, json_encode($data));
        $this->assertTrue($this->actingAsFresh($this->moderator)->getJson('/api/v1/admin/learning/dashboard')->json('data.safety.can_open'));
        $this->actingAsFresh($this->reviewer)->getJson('/api/v1/admin/learning/dashboard')->assertForbidden();
        $this->actingAsFresh($this->learner)->getJson('/api/v1/admin/learning/dashboard')->assertForbidden();
    }

    public function test_the_database_keeps_reports_and_actions(): void
    {
        [$course] = $this->enrolled();
        $report = $this->report($this->learner, 'course', $course)->json('data.id');
        $action = $this->act($this->moderator, 'suspend_course', $course, 'Checking a concern.', $report)->json('data.id');
        $this->assertDatabaseRefuses(fn () => LearningReport::whereKey($report)->delete());
        $this->assertDatabaseRefuses(fn () => LearningModerationAction::whereKey($action)->update(['reason' => 'Something else.']));
        $this->assertDatabaseRefuses(fn () => LearningModerationAction::whereKey($action)->delete());
        $this->assertDatabaseRefuses(fn () => LearningModerationAction::create(['target_type' => 'item', 'target_id' => $course, 'action' => 'suspend_course', 'reason' => 'Wrong pair.']));
        $this->assertDatabaseRefuses(fn () => LearningReport::create(['reporter_id' => $this->learner->id, 'target_type' => 'course', 'target_id' => $course, 'reason' => 'other', 'status' => 'open']));
    }

    public function test_the_download_and_account_deletion(): void
    {
        [$course] = $this->enrolled();
        $this->report($this->learner, 'course', $course, 'misleading', 'Says it leads to a job.')->assertCreated();
        $this->actingAsFresh($this->learner)->putJson('/api/v1/learning/notice-preferences', ['email' => ['courses' => false]])->assertOk();
        $export = app(LearningExport::class)->for($this->learner);
        $this->assertSame('Says it leads to a job.', $export['reports_made'][0]['details']);
        $this->assertSame('open', $export['reports_made'][0]['status']);
        $this->assertSame([['group' => 'courses', 'email' => false]], array_map(fn ($p) => ['group' => $p['group'], 'email' => $p['email']], $export['notice_preferences']));
        $this->act($this->moderator, 'warn_provider', $this->providerId())->assertCreated();
        $this->assertSame('warn_provider', app(LearningExport::class)->for($this->trainer)['moderation_notices'][0]['action']);

        app(AccountDeletionService::class)->delete($this->learner->fresh());
        $this->assertNull(LearningReport::value('reporter_id'));
        $this->assertSame(1, LearningReport::count());
        $this->assertSame(0, DB::table('learning_notice_preferences')->count());
    }

    private function assertDatabaseRefuses(callable $write): void
    {
        try {
            DB::transaction(function () use ($write) {
                $write();
            });
        } catch (QueryException) {
            $this->addToAssertionCount(1);

            return;
        }
        $this->fail('The database accepted a write it should refuse.');
    }
}
