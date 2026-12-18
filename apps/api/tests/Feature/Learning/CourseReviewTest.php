<?php

namespace Tests\Feature\Learning;

use App\Models\User;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Identity\Models\Role;
use App\Modules\Identity\Services\AccountDeletionService;
use App\Modules\Learning\Models\LearningCategory;
use App\Modules\Learning\Models\LearningCourse;
use App\Modules\Learning\Models\LearningCourseVersion;
use App\Modules\Learning\Models\LearningItem;
use App\Modules\Learning\Models\LearningModule;
use App\Modules\Learning\Models\LearningProvider;
use App\Modules\Learning\Models\LearningReview;
use App\Modules\Learning\Models\LearningVersionEvent;
use App\Modules\Learning\Models\LearningVideoHost;
use App\Modules\Learning\Services\LearningExport;
use App\Modules\Learning\Services\LearningKeys;
use App\Modules\Mentorship\Models\OrganisationMemberPermission as Key;
use App\Modules\Opportunities\Models\Organisation;
use App\Modules\Opportunities\Models\OrganisationMember;
use App\Modules\Opportunities\Notifications\OpportunityNotice;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\Feature\Documents\DocumentsTestCase;

/** M8.4 (M8_4_PLAN, D-233): sending for review, reviewing, publishing, frozen versions and new versions. */
class CourseReviewTest extends DocumentsTestCase
{
    private const API = '/api/v1/learning/authoring';

    private const ADMIN = '/api/v1/admin/learning/reviews';

    private const CHECKLIST = ['accurate' => true, 'safe' => true, 'no_collection' => true, 'fits' => true, 'summaries' => true, 'rights' => true];

    private User $trainer;

    private User $reviewer;

    private User $reviewer2;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->trainer = $this->user('training_partner');
        $this->actingAsFresh($this->trainer)->postJson('/api/v1/learning/provider', ['public_name' => 'Mwila Phiri Training'])->assertCreated();
        $this->reviewer = $this->user('learning_reviewer');
        $this->reviewer2 = $this->user('learning_reviewer');
    }

    private function provider(): LearningProvider
    {
        return LearningProvider::where('user_id', $this->trainer->id)->firstOrFail();
    }

    private function c(string $course, string $path = ''): string
    {
        return self::API."/courses/{$course}{$path}";
    }

    /** A course with everything V2 asks for. */
    private function readyCourse(?User $author = null, ?LearningProvider $provider = null): string
    {
        $author ??= $this->trainer;
        $course = $this->actingAsFresh($author)->postJson(self::API.'/courses', ['provider_id' => ($provider ?? $this->provider())->id, 'title' => 'Bookkeeping basics'])->assertCreated()->json('data.id');
        $this->actingAsFresh($author)->putJson($this->c($course, '/draft'), [
            'revision' => 1, 'summary' => 'Keep simple books for a market stall and see your profit.', 'objectives' => ['Record sales'],
            'category_id' => LearningCategory::where('active', true)->value('id'), 'level' => 'beginner', 'estimated_hours' => 2,
        ])->assertOk();
        $module = $this->actingAsFresh($author)->postJson($this->c($course, '/modules'), ['title' => 'Getting started'])->assertCreated()->json('data.modules.0.id');
        $lesson = $this->actingAsFresh($author)->postJson($this->c($course, "/modules/{$module}/lessons"), ['title' => 'Why keep books'])->assertCreated()->json('data.modules.0.lessons.0.id');
        $this->actingAsFresh($author)->postJson($this->c($course, "/lessons/{$lesson}/items"), ['kind' => 'text', 'title' => 'Welcome', 'body' => 'Books show where money goes.', 'required' => true])->assertCreated();
        $this->rights($author, $course);

        return $course;
    }

    private function rights(User $author, string $course): void
    {
        $revision = $this->actingAsFresh($author)->getJson($this->c($course))->json('data.version.revision');
        $this->actingAsFresh($author)->putJson($this->c($course, '/rights'), ['revision' => $revision, 'confirmed' => true])->assertOk();
    }

    private function submit(User $author, string $course): string
    {
        $revision = $this->actingAsFresh($author)->getJson($this->c($course))->json('data.version.revision');

        return $this->actingAsFresh($author)->postJson($this->c($course, '/submit'), ['revision' => $revision])->assertOk()
            ->assertJsonPath('data.version.status', 'submitted')->json('data.version.id');
    }

    private function publish(string $course, ?User $author = null): string
    {
        $version = $this->submit($author ?? $this->trainer, $course);
        $this->actingAsFresh($this->reviewer)->postJson(self::ADMIN."/{$version}/claim")->assertOk();
        $this->actingAsFresh($this->reviewer)->postJson(self::ADMIN."/{$version}/approve", ['checklist' => self::CHECKLIST])->assertOk();

        return $version;
    }

    private function assertDatabaseRefuses(callable $write): void
    {
        try {
            DB::transaction(fn () => $write());
            $this->fail('The database accepted a write it should refuse.');
        } catch (QueryException) {
            $this->addToAssertionCount(1);
        }
    }

    // ---- Readiness and submission (V2) -----------------------------------------------------------------

    public function test_a_course_is_sent_only_when_complete(): void
    {
        $course = $this->actingAsFresh($this->trainer)->postJson(self::API.'/courses', ['provider_id' => $this->provider()->id, 'title' => 'Bookkeeping basics'])->json('data.id');
        $missing = $this->actingAsFresh($this->trainer)->getJson($this->c($course, '/readiness'))->assertOk()->json('data.*.key');
        $this->assertEqualsCanonicalizing(['summary', 'objectives', 'category_id', 'level', 'estimated_hours', 'structure', 'required', 'rights'], array_values(array_unique($missing)));
        $this->actingAsFresh($this->trainer)->postJson($this->c($course, '/submit'), ['revision' => 1])->assertJsonValidationErrors('readiness');

        // A file still being checked blocks submission; once clean it doesn't.
        $ready = $this->readyCourse();
        $doc = $this->document($this->trainer, ['purpose' => 'learning', 'original_name' => 'cash-book.pdf'])->id;
        $lesson = LearningItem::firstOrFail()->lesson_id;
        $this->actingAsFresh($this->trainer)->postJson($this->c($ready, "/lessons/{$lesson}/items"), ['kind' => 'file', 'title' => 'Cash book', 'document_id' => $doc, 'file_mode' => 'download'])->assertCreated();
        $this->assertContains('Wait for the security check on "Cash book".', $this->actingAsFresh($this->trainer)->getJson($this->c($ready, '/readiness'))->json('data.*.message'));
        DB::table('documents')->where('id', $doc)->update(['scan_status' => 'clean', 'scanned_at' => now()]);

        // A switched-off video host blocks it too.
        $this->actingAsFresh($this->trainer)->postJson($this->c($ready, "/lessons/{$lesson}/items"), ['kind' => 'video', 'title' => 'A tour', 'url' => 'https://vimeo.com/76979871', 'summary' => 'A five-minute tour of a simple cash book.'])->assertCreated();
        LearningVideoHost::where('key', 'vimeo')->update(['active' => false]);
        $this->assertContains('videos', $this->actingAsFresh($this->trainer)->getJson($this->c($ready, '/readiness'))->json('data.*.key'));
        LearningVideoHost::where('key', 'vimeo')->update(['active' => true]);

        // A stale revision is refused (C7), the right one sends it.
        $this->actingAsFresh($this->trainer)->postJson($this->c($ready, '/submit'), ['revision' => 1])->assertStatus(409);
        $this->submit($this->trainer, $ready);
        $this->assertSame(1, AuditLog::where('action', 'learning.course.submitted')->count());
    }

    public function test_a_submitted_version_is_frozen_also_in_the_database(): void
    {
        $course = $this->readyCourse();
        $version = $this->submit($this->trainer, $course);
        $show = $this->actingAsFresh($this->trainer)->getJson($this->c($course))->assertOk()
            ->assertJsonPath('data.editable', false)->assertJsonPath('data.can.withdraw', true)->assertJsonPath('data.can.submit', false)->assertJsonPath('data.can.delete', false)->json('data');
        $this->actingAsFresh($this->trainer)->putJson($this->c($course, '/draft'), ['revision' => $show['version']['revision'], 'title' => 'Changed title'])
            ->assertStatus(409)->assertJsonPath('message', 'This version is with YTP for review. Withdraw it from review to make changes.');
        $this->actingAsFresh($this->trainer)->postJson($this->c($course, '/modules'), ['title' => 'Another'])->assertStatus(409);

        $this->assertDatabaseRefuses(fn () => LearningCourseVersion::whereKey($version)->update(['title' => 'Sneaky']));
        $this->assertDatabaseRefuses(fn () => LearningModule::where('version_id', $version)->update(['title' => 'Sneaky']));
        $this->assertDatabaseRefuses(fn () => LearningItem::query()->update(['title' => 'Sneaky']));
        $this->assertDatabaseRefuses(fn () => LearningModule::create(['version_id' => $version, 'position' => 2, 'title' => 'Sneaky']));
        $this->assertDatabaseRefuses(fn () => LearningCourseVersion::whereKey($version)->update(['status' => 'published']));
        $this->assertDatabaseRefuses(fn () => LearningCourseVersion::create(['course_id' => $course, 'version_no' => 9, 'status' => 'published', 'title' => 'Sneaky']));
        $this->assertDatabaseRefuses(fn () => LearningCourseVersion::whereKey($version)->delete());

        // C8: never deleted once sent, also after withdrawing.
        $this->actingAsFresh($this->trainer)->postJson($this->c($course, '/withdraw'))->assertOk()->assertJsonPath('data.version.status', 'draft');
        $this->actingAsFresh($this->trainer)->deleteJson($this->c($course))->assertStatus(409);
    }

    // ---- Reviewing (V1, V3, V4, V7 to V9, V13) --------------------------------------------------------

    public function test_review_with_claims_changes_requested_and_approval(): void
    {
        $course = $this->readyCourse();
        $version = $this->submit($this->trainer, $course);
        $queue = $this->actingAsFresh($this->reviewer)->getJson(self::ADMIN)->assertOk()->json();
        $this->assertSame($version, $queue['data'][0]['id']);
        $this->assertTrue($queue['data'][0]['is_new']);
        $this->assertCount(6, $queue['checklist']);

        // V7: one reviewer at a time; giving back and taking over.
        $this->actingAsFresh($this->reviewer)->postJson(self::ADMIN."/{$version}/claim")->assertOk()->assertJsonPath('data.mine', true);
        $this->actingAsFresh($this->reviewer2)->postJson(self::ADMIN."/{$version}/claim")->assertStatus(409);
        $this->actingAsFresh($this->reviewer2)->postJson(self::ADMIN."/{$version}/approve", ['checklist' => self::CHECKLIST])->assertStatus(409);
        $this->actingAsFresh($this->reviewer2)->postJson(self::ADMIN."/{$version}/take-over")->assertOk()->assertJsonPath('data.mine', true);
        $this->actingAsFresh($this->reviewer2)->postJson(self::ADMIN."/{$version}/release")->assertOk();
        $this->assertSame('submitted', LearningCourseVersion::find($version)->status);
        $this->actingAsFresh($this->reviewer)->postJson(self::ADMIN."/{$version}/claim")->assertOk();

        // V8: changes need a reason of 20 characters or more.
        $this->actingAsFresh($this->reviewer)->postJson(self::ADMIN."/{$version}/request-changes", ['message' => 'Too short.'])->assertJsonValidationErrors('message');
        $this->actingAsFresh($this->reviewer)->postJson(self::ADMIN."/{$version}/request-changes", ['message' => 'Please add a lesson on keeping receipts.'])->assertOk();
        Notification::assertSentTo($this->trainer, OpportunityNotice::class, fn (OpportunityNotice $n) => $n->kind === 'learning_course_changes_requested'
            && str_contains(implode(' ', $n->lines), 'Message from the YTP reviewer: Please add a lesson on keeping receipts.'));

        // V4: the same version opens again.
        $show = $this->actingAsFresh($this->trainer)->getJson($this->c($course))->assertJsonPath('data.version.status', 'changes_requested')->assertJsonPath('data.editable', true)->json('data');
        $this->actingAsFresh($this->trainer)->putJson($this->c($course, '/draft'), ['revision' => $show['version']['revision'], 'title' => 'Bookkeeping for traders'])->assertOk();
        $this->assertSame($version, $this->submit($this->trainer, $course));

        // The author's history: "YTP reviewer", no claims, the message.
        $history = $this->actingAsFresh($this->trainer)->getJson($this->c($course, '/history'))->assertOk()->json('data');
        $asked = collect($history)->firstWhere('event', 'changes_requested');
        $this->assertSame('YTP reviewer', $asked['by']);
        $this->assertSame('Please add a lesson on keeping receipts.', $asked['message']);
        $this->assertNull(collect($history)->firstWhere('event', 'claimed'));
        $this->assertStringNotContainsString($this->reviewer->last_name, json_encode($history));

        // V9: approval needs the whole checklist; V1: approving publishes.
        $this->actingAsFresh($this->reviewer2)->postJson(self::ADMIN."/{$version}/claim")->assertOk();
        $this->actingAsFresh($this->reviewer2)->postJson(self::ADMIN."/{$version}/approve", ['checklist' => ['accurate' => true]])->assertJsonValidationErrors('checklist');
        $this->actingAsFresh($this->reviewer2)->postJson(self::ADMIN."/{$version}/approve", ['checklist' => self::CHECKLIST, 'message' => 'Clear and useful.'])->assertOk();
        $this->actingAsFresh($this->trainer)->getJson($this->c($course))->assertJsonPath('data.version.status', 'published')
            ->assertJsonPath('data.published.version_no', 1)->assertJsonPath('data.can.unpublish', true)->assertJsonPath('data.can.start_version', true)->assertJsonPath('data.published_version_no', 1);
        $this->assertSame(['approved', 'published'], LearningVersionEvent::where('version_id', $version)->whereIn('event', ['approved', 'published'])->orderBy('created_at')->orderBy('event')->pluck('event')->all());
        Notification::assertSentTo($this->trainer, OpportunityNotice::class, fn (OpportunityNotice $n) => $n->kind === 'learning_course_approved' && in_array('mail', $n->channels, true) && in_array('database', $n->channels, true)); // M8.10 (N1): also in the learning list

        // Staff see reviewer names.
        $staff = $this->actingAsFresh($this->reviewer)->getJson(self::ADMIN."/{$version}")->assertOk()->json('data.history');
        $this->assertSame($this->reviewer2->full_name, collect($staff)->firstWhere('event', 'approved')['by']);
        foreach (['claimed', 'released', 'taken_over', 'changes_requested', 'approved'] as $action) {
            $this->assertGreaterThanOrEqual(1, AuditLog::where('action', "learning.course.{$action}")->count(), $action);
        }
    }

    public function test_withdrawing_during_review_ends_the_reviewers_turn(): void
    {
        $course = $this->readyCourse();
        $version = $this->submit($this->trainer, $course);
        $this->actingAsFresh($this->reviewer)->postJson(self::ADMIN."/{$version}/claim")->assertOk();
        $this->actingAsFresh($this->trainer)->postJson($this->c($course, '/withdraw'))->assertOk()->assertJsonPath('data.editable', true);
        $this->assertSame('withdrawn', LearningReview::firstOrFail()->decision);
        $this->actingAsFresh($this->reviewer)->postJson(self::ADMIN."/{$version}/approve", ['checklist' => self::CHECKLIST])->assertStatus(409);
    }

    // ---- Conflicts and access (V6, Z2) ----------------------------------------------------------------

    public function test_nobody_reviews_their_own_organisations_course_or_a_course_they_wrote(): void
    {
        $owner = $this->user('employer');
        $manager = $this->user('employer');
        $org = Organisation::create(['name' => 'Kitwe Skills Trust', 'type' => 'ngo', 'contact_email' => 'trust@example.org']);
        $ownerMember = OrganisationMember::create(['organisation_id' => $org->id, 'user_id' => $owner->id, 'role' => 'owner', 'joined_at' => now()]);
        $managerMember = OrganisationMember::create(['organisation_id' => $org->id, 'user_id' => $manager->id, 'role' => 'recruiter', 'joined_at' => now()]);
        Key::create(['organisation_member_id' => $managerMember->id, 'permission' => LearningKeys::MANAGER, 'granted_by' => $owner->id, 'granted_at' => now()]);
        $provider = LearningProvider::create(['organisation_id' => $org->id, 'public_name' => 'Kitwe Skills Academy', 'status' => 'approved']);
        $course = $this->readyCourse($manager, $provider);
        $version = $this->submit($manager, $course);

        // The owner, a member, becomes a reviewer: refused, by the service and by the database.
        $owner->roles()->attach(Role::where('slug', 'learning_reviewer')->value('id'));
        $this->actingAsFresh($owner)->postJson(self::ADMIN."/{$version}/claim")->assertForbidden()
            ->assertJsonPath('message', 'You belong to the organisation that wrote this course. Another reviewer must review it.');
        $this->assertDatabaseRefuses(fn () => LearningReview::create(['version_id' => $version, 'reviewer_id' => $owner->id, 'claimed_at' => now()]));
        $this->assertSame('You belong to the organisation that wrote this course.', collect($this->actingAsFresh($owner)->getJson(self::ADMIN)->json('data'))->firstWhere('id', $version)['conflict']);

        // The manager leaves the organisation and becomes a reviewer: still refused, they wrote it.
        $managerMember->delete();
        $manager->roles()->attach(Role::where('slug', 'learning_reviewer')->value('id'));
        $this->actingAsFresh($manager)->postJson(self::ADMIN."/{$version}/claim")->assertForbidden();
        $this->assertDatabaseRefuses(fn () => LearningReview::create(['version_id' => $version, 'reviewer_id' => $manager->id, 'claimed_at' => now()]));

        // A trainer who is also a reviewer can't review their own course.
        $this->trainer->roles()->attach(Role::where('slug', 'learning_reviewer')->value('id'));
        $own = $this->submit($this->trainer, $this->readyCourse());
        $this->actingAsFresh($this->trainer)->postJson(self::ADMIN."/{$own}/claim")->assertForbidden();
        unset($ownerMember);
    }

    public function test_only_learning_reviewers_reach_the_review_routes(): void
    {
        $version = $this->submit($this->trainer, $this->readyCourse());
        foreach (['iaz_admin', 'super_admin', 'iaz_staff', 'employer', 'youth'] as $role) {
            $user = $this->user($role);
            $this->actingAsFresh($user)->getJson(self::ADMIN)->assertForbidden();
            $this->actingAsFresh($user)->getJson(self::ADMIN."/{$version}")->assertForbidden();
            $this->actingAsFresh($user)->postJson(self::ADMIN."/{$version}/claim")->assertForbidden();
        }
        // Instructors and owners read but don't send or withdraw (403); strangers get 404.
        $stranger = $this->user('training_partner');
        $course = LearningCourseVersion::find($version)->course_id;
        $this->actingAsFresh($stranger)->postJson($this->c($course, '/withdraw'))->assertNotFound();
        $this->actingAsFresh($stranger)->getJson($this->c($course, '/history'))->assertNotFound();
        // A draft never sent is not visible to staff.
        $draft = $this->actingAsFresh($this->trainer)->postJson(self::API.'/courses', ['provider_id' => $this->provider()->id, 'title' => 'Private draft'])->json('data.version.id');
        $this->actingAsFresh($this->reviewer)->getJson(self::ADMIN."/{$draft}")->assertNotFound();
    }

    // ---- Rejection, new versions, publishing (V5, V10, V11, V14) --------------------------------------

    public function test_rejection_then_a_new_version_from_it(): void
    {
        $course = $this->readyCourse();
        $version = $this->submit($this->trainer, $course);
        $this->actingAsFresh($this->reviewer)->postJson(self::ADMIN."/{$version}/claim")->assertOk();
        $this->actingAsFresh($this->reviewer)->postJson(self::ADMIN."/{$version}/reject", ['message' => 'This course copies a published book word for word.'])->assertOk();
        $this->actingAsFresh($this->trainer)->getJson($this->c($course))->assertJsonPath('data.version.status', 'rejected')
            ->assertJsonPath('data.editable', false)->assertJsonPath('data.can.start_version', true);
        $this->actingAsFresh($this->trainer)->putJson($this->c($course, '/draft'), ['revision' => 99, 'title' => 'Changed'])->assertStatus(409)
            ->assertJsonPath('message', 'This version is closed. Choose "Make changes" to start a new version.');

        $v2 = $this->actingAsFresh($this->trainer)->postJson($this->c($course, '/versions'))->assertCreated()
            ->assertJsonPath('data.version.version_no', 2)->assertJsonPath('data.version.status', 'draft')
            ->assertJsonPath('data.version.rights.confirmed', false)->assertJsonPath('data.modules.0.lessons.0.items.0.title', 'Welcome')->json('data.version.id');
        $this->actingAsFresh($this->trainer)->postJson($this->c($course, '/versions'))->assertStatus(409);
        $this->assertSame($version, LearningCourseVersion::find($v2)->based_on_version_id);
        $this->rights($this->trainer, $course);
        $this->submit($this->trainer, $course);
        $this->assertFalse(collect($this->actingAsFresh($this->reviewer)->getJson(self::ADMIN)->json('data'))->firstWhere('id', $v2)['is_new']);
    }

    public function test_changes_to_a_published_course_are_reviewed_and_supersede_it(): void
    {
        $course = $this->readyCourse();
        $v1 = $this->publish($course);

        $v2 = $this->actingAsFresh($this->trainer)->postJson($this->c($course, '/versions'))->assertCreated()->json('data');
        $lesson = $v2['modules'][0]['lessons'][0]['id'];
        $this->actingAsFresh($this->trainer)->putJson($this->c($course, '/draft'), ['revision' => $v2['version']['revision'], 'title' => 'Bookkeeping for traders', 'level' => 'intermediate'])->assertOk();
        $this->actingAsFresh($this->trainer)->postJson($this->c($course, "/lessons/{$lesson}/items"), ['kind' => 'link', 'title' => 'Turnover tax', 'url' => 'https://www.zra.org.zm/'])->assertCreated();
        $this->actingAsFresh($this->trainer)->putJson($this->c($course, '/items/'.$v2['modules'][0]['lessons'][0]['items'][0]['id']), ['body' => 'Books show where every kwacha goes.'])->assertOk();
        $newModule = $this->actingAsFresh($this->trainer)->postJson($this->c($course, '/modules'), ['title' => 'Monthly profit'])->assertCreated()->json('data.modules.1.id');
        $newLesson = $this->actingAsFresh($this->trainer)->postJson($this->c($course, "/modules/{$newModule}/lessons"), ['title' => 'Counting profit'])->assertCreated()->json('data.modules.1.lessons.0.id');
        $this->actingAsFresh($this->trainer)->postJson($this->c($course, "/lessons/{$newLesson}/items"), ['kind' => 'text', 'title' => 'Profit', 'body' => 'Sales minus costs.'])->assertCreated();
        // The published version is still live while version 2 is written.
        $this->assertSame('published', LearningCourseVersion::find($v1)->status);
        $this->rights($this->trainer, $course);
        $version2 = $this->submit($this->trainer, $course);

        // V14: "What changed".
        $changes = $this->actingAsFresh($this->reviewer)->getJson(self::ADMIN."/{$version2}")->assertOk()->json('data.changes');
        $this->assertSame(1, $changes['base_version_no']);
        $this->assertEqualsCanonicalizing(['Title', 'Level'], $changes['fields']);
        $this->assertContains(['part' => 'item', 'title' => 'Turnover tax', 'change' => 'added'], $changes['parts']);
        $this->assertContains(['part' => 'item', 'title' => 'Welcome', 'change' => 'changed'], $changes['parts']);
        $this->assertContains(['part' => 'module', 'title' => 'Monthly profit', 'change' => 'added'], $changes['parts']);

        $this->actingAsFresh($this->reviewer)->postJson(self::ADMIN."/{$version2}/claim")->assertOk();
        $this->actingAsFresh($this->reviewer)->postJson(self::ADMIN."/{$version2}/approve", ['checklist' => self::CHECKLIST])->assertOk();
        $this->assertSame(['superseded', 'published'], [LearningCourseVersion::find($v1)->status, LearningCourseVersion::find($version2)->status]);

        // V11: unpublish and publish again without review.
        $this->actingAsFresh($this->trainer)->postJson($this->c($course, '/unpublish'))->assertOk()->assertJsonPath('data.can.republish', true);
        $this->actingAsFresh($this->trainer)->postJson($this->c($course, '/unpublish'))->assertStatus(409);
        $this->actingAsFresh($this->trainer)->postJson($this->c($course, '/republish'))->assertOk()->assertJsonPath('data.published.status', 'published');
        $this->assertDatabaseRefuses(fn () => LearningCourseVersion::create(['course_id' => $course, 'version_no' => 9, 'status' => 'draft', 'title' => 'Another']) && DB::statement("UPDATE learning_course_versions SET status = 'submitted' WHERE version_no = 9")
            && DB::statement("UPDATE learning_course_versions SET status = 'in_review' WHERE version_no = 9") && DB::statement("UPDATE learning_course_versions SET status = 'approved' WHERE version_no = 9")
            && DB::statement("UPDATE learning_course_versions SET status = 'published' WHERE version_no = 9"));
    }

    // ---- Provider changes (V12) -----------------------------------------------------------------------

    public function test_suspension_pauses_and_withdrawal_returns_and_unpublishes(): void
    {
        $published = $this->readyCourse();
        $this->publish($published);
        $waiting = $this->submit($this->trainer, $this->readyCourse());
        $admin = $this->user('iaz_admin');
        $provider = $this->provider()->id;

        $this->actingAsFresh($admin)->postJson("/api/v1/admin/learning/providers/{$provider}/suspend", ['reason' => 'Checking a complaint about this provider.'])->assertOk();
        $this->assertTrue(collect($this->actingAsFresh($this->reviewer)->getJson(self::ADMIN)->json('data'))->firstWhere('id', $waiting)['paused']);
        $this->actingAsFresh($this->reviewer)->postJson(self::ADMIN."/{$waiting}/claim")->assertStatus(409);
        $this->actingAsFresh($admin)->postJson("/api/v1/admin/learning/providers/{$provider}/reinstate")->assertOk();
        $this->actingAsFresh($this->reviewer)->postJson(self::ADMIN."/{$waiting}/claim")->assertOk();

        $this->actingAsFresh($this->trainer)->postJson('/api/v1/learning/provider/withdraw')->assertOk();
        $this->assertSame('draft', LearningCourseVersion::find($waiting)->status);
        $this->assertSame('provider_withdrawn', LearningReview::where('version_id', $waiting)->value('decision'));
        $this->assertSame('unpublished', LearningCourse::find($published)->lastPublishedVersion()->status);
        $this->assertSame(2, LearningVersionEvent::where('reason', 'provider_withdrawn')->count());
    }

    // ---- Accounts and data download -------------------------------------------------------------------

    public function test_accounts_with_published_courses_and_reviews_can_be_deleted(): void
    {
        $course = $this->readyCourse();
        $version = $this->publish($course);

        $export = app(LearningExport::class)->for($this->reviewer);
        $this->assertSame('approved', $export['reviews_made'][0]['decision']);
        $mine = app(LearningExport::class)->for($this->trainer);
        $this->assertSame('published', $mine['courses_created'][0]['versions'][0]['status']);

        app(AccountDeletionService::class)->delete($this->reviewer->fresh());
        $this->assertNull(LearningReview::firstOrFail()->reviewer_id);
        $this->assertNull(LearningVersionEvent::where('event', 'approved')->firstOrFail()->actor_id);
        app(AccountDeletionService::class)->delete($this->trainer->fresh());
        $this->assertSame(0, LearningCourse::count());
        $this->assertNull(LearningCourseVersion::find($version));
    }

    public function test_an_organisation_author_with_a_published_course_can_delete_their_account(): void
    {
        $owner = $this->user('employer');
        $org = Organisation::create(['name' => 'Kitwe Skills Trust', 'type' => 'ngo', 'contact_email' => 'trust@example.org']);
        OrganisationMember::create(['organisation_id' => $org->id, 'user_id' => $owner->id, 'role' => 'owner', 'joined_at' => now()]);
        $manager = $this->user('employer');
        $member = OrganisationMember::create(['organisation_id' => $org->id, 'user_id' => $manager->id, 'role' => 'recruiter', 'joined_at' => now()]);
        Key::create(['organisation_member_id' => $member->id, 'permission' => LearningKeys::MANAGER, 'granted_by' => $owner->id, 'granted_at' => now()]);
        $provider = LearningProvider::create(['organisation_id' => $org->id, 'public_name' => 'Kitwe Skills Academy', 'status' => 'approved']);
        $course = $this->readyCourse($manager, $provider);
        $version = $this->publish($course, $manager);
        Notification::assertSentTo($owner, OpportunityNotice::class, fn (OpportunityNotice $n) => $n->kind === 'learning_course_approved' && $n->workspace === 'employer');

        app(AccountDeletionService::class)->delete($manager->fresh());
        $this->assertSame('published', LearningCourseVersion::find($version)->status);
        $this->assertNull(LearningCourseVersion::find($version)->created_by);
    }
}
