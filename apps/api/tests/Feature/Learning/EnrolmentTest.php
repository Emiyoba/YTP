<?php

namespace Tests\Feature\Learning;

use App\Models\User;
use App\Modules\Identity\Services\AccountDeletionService;
use App\Modules\Learning\Models\LearningCategory;
use App\Modules\Learning\Models\LearningCourse;
use App\Modules\Learning\Models\LearningEnrolment;
use App\Modules\Learning\Models\LearningItem;
use App\Modules\Learning\Models\LearningItemCompletion;
use App\Modules\Learning\Models\LearningProvider;
use App\Modules\Learning\Services\LearningExport;
use App\Modules\Learning\Services\Providers;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Documents\DocumentsTestCase;

/** M8.6 (M8_6_PLAN, D-243): enrolment, learning and progress. */
class EnrolmentTest extends DocumentsTestCase
{
    private const API = '/api/v1/learning/authoring';

    private const ADMIN = '/api/v1/admin/learning/reviews';

    private const ME = '/api/v1/learning';

    private const CHECKLIST = ['accurate' => true, 'safe' => true, 'no_collection' => true, 'fits' => true, 'summaries' => true, 'rights' => true];

    private User $trainer;

    private User $reviewer;

    private User $learner;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->trainer = $this->user('training_partner');
        $this->actingAsFresh($this->trainer)->postJson('/api/v1/learning/provider', ['public_name' => 'Mwila Phiri Training'])->assertCreated();
        $this->reviewer = $this->user('learning_reviewer');
        $this->learner = $this->user('youth');
        $this->learner->forceFill(['first_name' => 'Chanda', 'last_name' => 'Mwale'])->save();
    }

    private function provider(): LearningProvider
    {
        return LearningProvider::where('user_id', $this->trainer->id)->firstOrFail();
    }

    private function c(string $course, string $path = ''): string
    {
        return self::API."/courses/{$course}{$path}";
    }

    /** A published course: one module, one lesson, a required text, an optional text and a required file. */
    private function published(): string
    {
        $t = $this->trainer;
        $course = $this->actingAsFresh($t)->postJson(self::API.'/courses', ['provider_id' => $this->provider()->id, 'title' => 'Bookkeeping basics'])->assertCreated()->json('data.id');
        $this->actingAsFresh($t)->putJson($this->c($course, '/draft'), [
            'revision' => 1, 'summary' => 'Keep simple books for a market stall.', 'objectives' => ['Record sales'],
            'category_id' => LearningCategory::where('active', true)->value('id'), 'level' => 'beginner', 'estimated_hours' => 2,
        ])->assertOk();
        $module = $this->actingAsFresh($t)->postJson($this->c($course, '/modules'), ['title' => 'Getting started'])->assertCreated()->json('data.modules.0.id');
        $lesson = $this->actingAsFresh($t)->postJson($this->c($course, "/modules/{$module}/lessons"), ['title' => 'Why keep books'])->assertCreated()->json('data.modules.0.lessons.0.id');
        $this->actingAsFresh($t)->postJson($this->c($course, "/lessons/{$lesson}/items"), ['kind' => 'text', 'title' => 'Welcome', 'body' => 'Books show where money goes.', 'required' => true])->assertCreated();
        $this->actingAsFresh($t)->postJson($this->c($course, "/lessons/{$lesson}/items"), ['kind' => 'text', 'title' => 'Extra reading', 'body' => 'More about books.', 'required' => false])->assertCreated();
        $doc = $this->document($t, ['purpose' => 'learning', 'original_name' => 'cash-book.pdf', 'scan_status' => 'clean', 'scanned_at' => now()])->id;
        $this->actingAsFresh($t)->postJson($this->c($course, "/lessons/{$lesson}/items"), ['kind' => 'file', 'title' => 'Cash book', 'document_id' => $doc, 'file_mode' => 'download', 'required' => true])->assertCreated();
        $this->publish($course);

        return $course;
    }

    private function publish(string $course): void
    {
        $t = $this->trainer;
        $revision = $this->actingAsFresh($t)->getJson($this->c($course))->json('data.version.revision');
        $this->actingAsFresh($t)->putJson($this->c($course, '/rights'), ['revision' => $revision, 'confirmed' => true])->assertOk();
        $revision = $this->actingAsFresh($t)->getJson($this->c($course))->json('data.version.revision');
        $version = $this->actingAsFresh($t)->postJson($this->c($course, '/submit'), ['revision' => $revision])->assertOk()->json('data.version.id');
        $this->actingAsFresh($this->reviewer)->postJson(self::ADMIN."/{$version}/claim")->assertOk();
        $this->actingAsFresh($this->reviewer)->postJson(self::ADMIN."/{$version}/approve", ['checklist' => self::CHECKLIST])->assertOk();
    }

    private function slug(string $course): string
    {
        return LearningCourse::findOrFail($course)->slug;
    }

    private function enrol(string $course, ?User $who = null): string
    {
        return $this->actingAsFresh($who ?? $this->learner)->postJson(self::ME.'/courses/'.$this->slug($course).'/enrol')->assertSuccessful()->json('data.id');
    }

    /** @return array<string, string> item ids by title, from the learning view */
    private function items(string $enrolment): array
    {
        $modules = $this->actingAsFresh($this->learner)->getJson(self::ME."/enrolments/{$enrolment}")->assertOk()->json('data.modules');

        return collect($modules)->flatMap(fn ($m) => collect($m['lessons'])->flatMap(fn ($l) => $l['items']))->pluck('id', 'title')->all();
    }

    private function mark(string $enrolment, string $item, string $method = 'postJson'): TestResponse
    {
        return $this->actingAsFresh($this->learner)->{$method}(self::ME."/enrolments/{$enrolment}/items/{$item}/complete");
    }

    public function test_enrolment_is_free_one_per_course_and_pinned_to_its_version(): void
    {
        $course = $this->published();
        // Drafts and unknown courses can't be joined.
        $draft = $this->actingAsFresh($this->trainer)->postJson(self::API.'/courses', ['provider_id' => $this->provider()->id, 'title' => 'Draft'])->json('data.id');
        $this->actingAsFresh($this->learner)->postJson(self::ME.'/courses/'.$this->slug($draft).'/enrol')->assertNotFound();
        $this->actingAsFresh($this->learner)->getJson(self::ME.'/courses/'.$this->slug($course).'/enrolment')->assertOk()->assertJsonPath('data', null);

        $first = $this->actingAsFresh($this->learner)->postJson(self::ME.'/courses/'.$this->slug($course).'/enrol')->assertCreated()
            ->assertJsonPath('data.status', 'active')->assertJsonPath('data.version_no', 1)->assertJsonPath('data.progress.percent', 0)
            ->assertJsonPath('data.progress.required', 2)->json('data.id');
        $again = $this->actingAsFresh($this->learner)->postJson(self::ME.'/courses/'.$this->slug($course).'/enrol')->assertOk()->json('data.id');
        $this->assertSame($first, $again);
        $this->assertSame(1, LearningEnrolment::count());
        $this->actingAsFresh($this->learner)->getJson(self::ME.'/courses/'.$this->slug($course).'/enrolment')->assertJsonPath('data.id', $first);
        $this->assertDatabaseRefuses(fn () => DB::table('learning_enrolments')->insert([
            'id' => (string) Str::uuid(), 'user_id' => $this->learner->id, 'course_id' => $course, 'version_id' => LearningEnrolment::value('version_id'),
            'source' => 'open', 'status' => 'active', 'enrolled_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]));

        // A3: version 2 is published; the learner stays on version 1 and is told.
        $this->actingAsFresh($this->trainer)->postJson($this->c($course, '/versions'))->assertCreated();
        $this->publish($course);
        $this->actingAsFresh($this->learner)->getJson(self::ME."/enrolments/{$first}")->assertOk()
            ->assertJsonPath('data.version_no', 1)->assertJsonPath('data.newer_version_no', 2);
        // Someone new joins version 2.
        $other = $this->user('client');
        $this->actingAsFresh($other)->postJson(self::ME.'/courses/'.$this->slug($course).'/enrol')->assertCreated()->assertJsonPath('data.version_no', 2);
    }

    public function test_progress_comes_only_from_the_learners_marks_on_required_items(): void
    {
        $course = $this->published();
        $e = $this->enrol($course);
        $items = $this->items($e);
        $this->actingAsFresh($this->learner)->getJson(self::ME."/enrolments/{$e}")->assertJsonPath('data.continue_item_id', $items['Welcome']);

        // An optional item doesn't move progress; marking twice records once.
        $this->mark($e, $items['Extra reading'])->assertOk()->assertJsonPath('data.progress.percent', 0);
        $this->mark($e, $items['Welcome'])->assertOk()->assertJsonPath('data.progress.percent', 50)->assertJsonPath('data.continue_item_id', $items['Cash book']);
        $this->mark($e, $items['Welcome'])->assertOk();
        $this->assertSame(2, LearningItemCompletion::count());

        // A5: undo while active.
        $this->mark($e, $items['Welcome'], 'deleteJson')->assertOk()->assertJsonPath('data.progress.percent', 0);
        $this->mark($e, $items['Welcome'])->assertOk();
        $this->mark($e, $items['Cash book'])->assertOk()->assertJsonPath('data.status', 'completed')->assertJsonPath('data.progress.percent', 100);
        $this->assertNotNull(LearningEnrolment::value('completed_at'));
        $this->mark($e, $items['Cash book'], 'deleteJson')->assertStatus(409);
        $this->mark($e, $items['Cash book'])->assertOk(); // repeating a mark on a finished course is harmless

        // Items of another course are refused, by the service and the database.
        $other = $this->published();
        $foreign = LearningItem::whereNotIn('id', array_values($items))->value('id');
        $this->mark($e, $foreign)->assertNotFound();
        $this->assertDatabaseRefuses(fn () => DB::table('learning_item_completions')->insert(['id' => (string) Str::uuid(), 'enrolment_id' => $e, 'item_id' => $foreign, 'completed_at' => now()]));
        $this->assertNotSame($course, $other);
    }

    public function test_withdraw_and_rejoin(): void
    {
        $course = $this->published();
        $e = $this->enrol($course);
        $items = $this->items($e);
        $this->mark($e, $items['Welcome'])->assertOk();
        $this->actingAsFresh($this->learner)->postJson(self::ME."/enrolments/{$e}/withdraw")->assertOk()->assertJsonPath('data.status', 'withdrawn')->assertJsonPath('data.access', 'left');
        $this->mark($e, $items['Cash book'])->assertStatus(409);
        $this->actingAsFresh($this->learner)->postJson(self::ME."/enrolments/{$e}/withdraw")->assertStatus(409);

        // A8: the same version brings back the place and its marks.
        $this->assertSame($e, $this->enrol($course));
        $this->actingAsFresh($this->learner)->getJson(self::ME."/enrolments/{$e}")->assertJsonPath('data.status', 'active')->assertJsonPath('data.progress.percent', 50);

        // After a newer version, coming back starts fresh on it.
        $this->actingAsFresh($this->learner)->postJson(self::ME."/enrolments/{$e}/withdraw")->assertOk();
        $this->actingAsFresh($this->trainer)->postJson($this->c($course, '/versions'))->assertCreated();
        $this->publish($course);
        $fresh = $this->enrol($course);
        $this->assertNotSame($e, $fresh);
        $this->actingAsFresh($this->learner)->getJson(self::ME."/enrolments/{$fresh}")->assertJsonPath('data.version_no', 2)->assertJsonPath('data.progress.percent', 0);
        $this->assertSame(['withdrawn', 'active'], LearningEnrolment::orderBy('enrolled_at')->pluck('status')->all());
    }

    public function test_access_when_a_course_or_provider_changes(): void
    {
        $course = $this->published();
        $e = $this->enrol($course);
        $items = $this->items($e);

        // V11: unpublished keeps access.
        $this->actingAsFresh($this->trainer)->postJson($this->c($course, '/unpublish'))->assertOk();
        $this->actingAsFresh($this->learner)->getJson(self::ME."/enrolments/{$e}")->assertJsonPath('data.access', 'full')->assertJsonPath('data.modules.0.lessons.0.items.0.body', 'Books show where money goes.');
        $this->mark($e, $items['Welcome'])->assertOk();
        $this->actingAsFresh($this->trainer)->postJson($this->c($course, '/republish'))->assertOk();

        // A9: a suspended provider pauses the course; reinstatement brings it back.
        $staff = $this->user('super_admin');
        app(Providers::class)->suspend($staff, $this->provider()->id, 'Checking a complaint about this provider.');
        $view = $this->actingAsFresh($this->learner)->getJson(self::ME."/enrolments/{$e}")->assertJsonPath('data.access', 'paused');
        $this->assertArrayNotHasKey('body', $view->json('data.modules.0.lessons.0.items.0'));
        $this->mark($e, $items['Cash book'])->assertStatus(409)->assertJsonPath('message', 'This course is paused while YTP checks it. Your progress is kept.');
        $this->actingAsFresh($this->learner)->postJson(self::ME."/enrolments/{$e}/items/{$items['Cash book']}/file-link")->assertNotFound();
        app(Providers::class)->reinstate($staff, $this->provider()->id);
        $this->actingAsFresh($this->learner)->getJson(self::ME."/enrolments/{$e}")->assertJsonPath('data.access', 'full')->assertJsonPath('data.progress.percent', 50);

        // A10: the provider leaves; 90 days of access, then the record only.
        $this->actingAsFresh($this->trainer)->postJson('/api/v1/learning/provider/withdraw')->assertOk();
        $ends = $this->actingAsFresh($this->learner)->getJson(self::ME."/enrolments/{$e}")->assertJsonPath('data.access', 'full')->json('data.access_ends_at');
        $this->assertSame(now()->addDays(90)->toDateString(), substr($ends, 0, 10));
        $this->travel(91)->days();
        Artisan::call('ytp:learning-expire-enrolments');
        $view = $this->actingAsFresh($this->learner)->getJson(self::ME."/enrolments/{$e}")->assertJsonPath('data.status', 'expired')->assertJsonPath('data.access', 'ended');
        $this->assertArrayNotHasKey('body', $view->json('data.modules.0.lessons.0.items.0'));
        $view->assertJsonPath('data.progress.percent', 50);
        $this->assertSame(['enrolled', 'access_ending', 'expired'], DB::table('learning_enrolment_events')->where('enrolment_id', $e)->orderBy('created_at')->pluck('event')->all());
    }

    public function test_files_and_other_peoples_enrolments(): void
    {
        $course = $this->published();
        $e = $this->enrol($course);
        $items = $this->items($e);
        $link = $this->actingAsFresh($this->learner)->postJson(self::ME."/enrolments/{$e}/items/{$items['Cash book']}/file-link")->assertOk()->json('data.url');
        $this->assertStringContainsString('inline=0', $link); // a downloadable file downloads
        $this->actingAsFresh($this->learner)->postJson(self::ME."/enrolments/{$e}/items/{$items['Welcome']}/file-link")->assertNotFound();
        $view = $this->actingAsFresh($this->learner)->getJson(self::ME."/enrolments/{$e}")->json('data');
        $this->assertStringNotContainsString('document_id', json_encode($view));

        // Someone else reaches nothing of this enrolment.
        $stranger = $this->user('youth');
        foreach ([
            ['getJson', ''], ['postJson', '/withdraw'], ['postJson', "/items/{$items['Welcome']}/complete"],
            ['deleteJson', "/items/{$items['Welcome']}/complete"], ['postJson', "/items/{$items['Cash book']}/file-link"],
        ] as [$method, $path]) {
            $res = $this->actingAsFresh($stranger)->{$method}(self::ME."/enrolments/{$e}{$path}")->assertNotFound();
            $this->assertStringNotContainsString('Books show', $res->getContent());
        }
        $this->actingAsFresh($stranger)->getJson(self::ME.'/enrolments')->assertOk()->assertJsonPath('data', []);
        $this->assertSame('active', LearningEnrolment::findOrFail($e)->status);
    }

    public function test_providers_see_first_names_and_progress_only(): void
    {
        $course = $this->published();
        $e = $this->enrol($course);
        $this->mark($e, $this->items($e)['Welcome'])->assertOk();
        $res = $this->actingAsFresh($this->trainer)->getJson($this->c($course, '/learners'))->assertOk()
            ->assertJsonPath('data.0.first_name', 'Chanda')->assertJsonPath('data.0.percent', 50)->assertJsonPath('data.0.status', 'active')->assertJsonPath('data.0.version_no', 1);
        foreach (['Mwale', $this->learner->email, $this->learner->id] as $private) {
            $this->assertStringNotContainsString($private, $res->getContent());
        }
        $this->actingAsFresh($this->trainer)->getJson(self::API.'/courses')->assertJsonPath('data.0.learners', 1);
        $other = $this->user('training_partner');
        $this->actingAsFresh($other)->getJson($this->c($course, '/learners'))->assertNotFound();
        $this->actingAsFresh($this->learner)->getJson($this->c($course, '/learners'))->assertNotFound();
    }

    public function test_data_download_and_account_deletion(): void
    {
        $course = $this->published();
        $e = $this->enrol($course);
        $this->mark($e, $this->items($e)['Welcome'])->assertOk();
        $export = app(LearningExport::class)->for($this->learner)['enrolments'];
        $this->assertSame('Bookkeeping basics', $export[0]['course']);
        $this->assertSame('Welcome', $export[0]['items_marked_done'][0]['item']);

        app(AccountDeletionService::class)->delete($this->learner->fresh());
        $this->assertSame(0, LearningEnrolment::count());
        $this->assertSame(0, LearningItemCompletion::count());
        $this->assertSame(0, DB::table('learning_enrolment_events')->count());
    }

    /** A16: a trainer can always delete their account; their courses go, and learners' places in them with them. */
    public function test_a_trainer_with_learners_can_delete_their_account(): void
    {
        $course = $this->published();
        $e = $this->enrol($course);
        $items = $this->items($e);
        $this->mark($e, $items['Welcome'])->assertOk();
        $this->mark($e, $items['Cash book'])->assertOk()->assertJsonPath('data.status', 'completed');

        app(AccountDeletionService::class)->delete($this->trainer->fresh());
        $this->assertSame(0, LearningCourse::count());
        $this->assertSame(0, LearningEnrolment::count());
        $this->assertSame(0, LearningItemCompletion::count());
        $this->actingAsFresh($this->learner)->getJson(self::ME.'/enrolments')->assertOk()->assertJsonPath('data', []);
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
}
