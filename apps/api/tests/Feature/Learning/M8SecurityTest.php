<?php

namespace Tests\Feature\Learning;

use App\Models\User;
use App\Modules\Documents\Models\Document;
use App\Modules\Learning\Models\LearningCategory;
use App\Modules\Learning\Models\LearningCourse;
use App\Modules\Learning\Models\LearningCourseVersion;
use App\Modules\Learning\Models\LearningItem;
use App\Modules\Learning\Models\LearningLesson;
use App\Modules\Learning\Models\LearningModule;
use App\Modules\Learning\Models\LearningProvider;
use App\Modules\Learning\Models\LearningQuizOption;
use App\Modules\Learning\Models\LearningQuizQuestion;
use App\Modules\Learning\Models\LearningVideoHost;
use App\Modules\Opportunities\Models\Organisation;
use App\Modules\Opportunities\Models\OrganisationMember;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Identity\IdentityTestCase;

/**
 * M8 route-table security (M8_1_DESIGN §9, D-214), read from the route table so every new learning route is
 * covered: signed out 401; people without the permission or outside the organisation 403 or 404; no reason
 * text or other organisation's details in refusals.
 */
class M8SecurityTest extends IdentityTestCase
{
    use PublishesCourses;

    private const M8_URIS = '#^api/v1/(learning/|admin/learning/|employer/organisations/\{organisation\}/learning)#';

    private const SECRET = 'Internal note: documents did not match the register.';

    /** @var array<string, string> */
    private array $ids = [];

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $owner = $this->user('employer');
        $org = Organisation::create(['name' => 'Ndola Learning Hub', 'type' => 'ngo', 'contact_email' => 'hub@example.org']);
        DB::table('organisations')->where('id', $org->id)->update(['verification_status' => 'pending']);
        DB::table('organisations')->where('id', $org->id)->update(['verification_status' => 'verified', 'verified_at' => now(), 'verification_expires_at' => now()->addMonths(12)]);
        $member = OrganisationMember::create(['organisation_id' => $org->id, 'user_id' => $owner->id, 'role' => 'owner', 'joined_at' => now()]);
        $provider = LearningProvider::create(['organisation_id' => $org->id, 'public_name' => 'Ndola Learning Hub', 'status' => 'refused', 'reason' => self::SECRET]);
        $this->ids = ['organisation' => $org->id, 'member' => $member->id, 'provider' => $provider->id, 'category' => LearningCategory::value('id')];

        // M8.3: a draft course of that organisation with one item of each stored kind and a file.
        $course = LearningCourse::create(['provider_id' => $provider->id, 'slug' => 'ndola-basics', 'status' => 'active']);
        $version = LearningCourseVersion::create(['course_id' => $course->id, 'version_no' => 1, 'status' => 'draft', 'title' => 'Ndola Learning Hub basics', 'summary' => self::SECRET]);
        $module = LearningModule::create(['version_id' => $version->id, 'position' => 1, 'title' => 'Module one']);
        $lesson = LearningLesson::create(['module_id' => $module->id, 'position' => 1, 'title' => 'Lesson one']);
        $document = new Document;
        $document->forceFill([
            'organisation_id' => $org->id, 'uploaded_by' => $owner->id, 'purpose' => 'learning', 'original_name' => 'handout.pdf',
            'extension' => 'pdf', 'mime_type' => 'application/pdf', 'size_bytes' => 10, 'sha256' => str_repeat('a', 64),
            'storage_key' => 'organisations/x/documents/y', 'scan_status' => 'clean', 'scanned_at' => now(),
        ])->save();
        $item = LearningItem::create(['lesson_id' => $lesson->id, 'position' => 1, 'kind' => 'text', 'title' => 'Welcome', 'body' => self::SECRET]);
        LearningItem::create(['lesson_id' => $lesson->id, 'position' => 2, 'kind' => 'file', 'title' => 'Handout', 'document_id' => $document->id, 'file_mode' => 'view']);
        // M8.7: a quiz with one question whose text and right answer must never leak.
        $quiz = LearningItem::create(['lesson_id' => $lesson->id, 'position' => 3, 'kind' => 'quiz', 'title' => 'Check', 'pass_mark' => 70, 'max_attempts' => 3]);
        $question = LearningQuizQuestion::create(['item_id' => $quiz->id, 'position' => 1, 'kind' => 'one', 'text' => self::SECRET]);
        LearningQuizOption::create(['question_id' => $question->id, 'position' => 1, 'text' => 'Right', 'is_correct' => true]);
        LearningQuizOption::create(['question_id' => $question->id, 'position' => 2, 'text' => 'Wrong', 'is_correct' => false]);
        $this->ids += [
            'course' => $course->id, 'module' => $module->id, 'lesson' => $lesson->id, 'item' => $item->id,
            'document' => $document->id, 'host' => LearningVideoHost::value('id'),
            'version' => LearningCourseVersion::where('course_id', $course->id)->value('id'),
            // M8.6: the draft course's slug (not enrolable) and an enrolment that is nobody's here.
            'slug' => 'ndola-basics', 'enrolment' => '01a27f00-0000-7000-8000-000000000001',
            // M8.7: the quiz question, and an attempt that is nobody's here.
            'question' => $question->id, 'attempt' => '01a27f00-0000-7000-8000-000000000002',
            // M8.8: a certificate that is nobody's here.
            'certificate' => '01a27f00-0000-7000-8000-000000000003',
            // M8.9: a cohort, an invitation and a cohort link that are nobody's here.
            'cohort' => '01a27f00-0000-7000-8000-000000000004', 'invitation' => '01a27f00-0000-7000-8000-000000000005',
            'code' => 'ABCDEFGHJKLMNPQRSTUVWXYZ',
            // M8.10: a report, a moderation action and an appeal that are nobody's here.
            'report' => '01a27f00-0000-7000-8000-000000000006', 'action' => '01a27f00-0000-7000-8000-000000000007',
            'appeal' => '01a27f00-0000-7000-8000-000000000008',
        ];
    }

    /**
     * M8.10: any signed-in person may report (N6) and set their learning email choices (N2). Called with the matrix's
     * body these answer 422 (no target, no choices): nothing is written.
     */
    private const ANYONE_WRITES = ['api/v1/learning/reports', 'api/v1/learning/notice-preferences'];

    /** Lists and options any signed-in person may call: they answer with only that person's own courses. */
    private const OPEN_TO_ALL = ['api/v1/learning/authoring/courses', 'api/v1/learning/authoring/options', 'api/v1/learning/enrolments', 'api/v1/learning/courses/{slug}/enrolment', 'api/v1/learning/certificates',
        'api/v1/learning/invitations', 'api/v1/learning/cohorts', 'api/v1/learning/moderation', 'api/v1/learning/notice-preferences'];

    /** @return Collection<int, RoutingRoute> */
    private function m8Routes(): Collection
    {
        return collect(Route::getRoutes()->getRoutes())->filter(fn (RoutingRoute $r) => preg_match(self::M8_URIS, $r->uri()) === 1)->values();
    }

    private function method(RoutingRoute $route): string
    {
        return collect($route->methods())->first(fn ($m) => $m !== 'HEAD');
    }

    private function path(RoutingRoute $route): string
    {
        return '/'.preg_replace_callback('/\{(\w+)\??\}/', fn ($m) => $this->ids[$m[1]], $route->uri());
    }

    private function hit(?User $user, RoutingRoute $route): TestResponse
    {
        $this->resetRateLimits();
        $this->freshRequestGuards();
        $this->flushSession();
        if ($user !== null) {
            $this->actingAsFresh($user);
        }

        return $this->json($this->method($route), $this->path($route), ['public_name' => 'Taken over', 'reason' => 'Because I can.', 'keys' => [], 'name' => 'New category', 'provider_id' => $this->ids['provider'], 'title' => 'Taken over course']);
    }

    public function test_every_m8_route_refuses_signed_out_callers(): void
    {
        $routes = $this->m8Routes();
        $this->assertSame(123, $routes->count(), 'The matrix reads the M8 routes from the route table (M8.2 19, M8.3 27, M8.4 16, M8.6 9, M8.7 8, M8.8 12, M8.9 19, M8.10 13)');
        foreach ($routes as $route) {
            $response = $this->hit(null, $route);
            $this->assertSame(401, $response->status(), $this->method($route).' '.$route->uri());
            $this->assertStringNotContainsString(self::SECRET, $response->getContent());
        }
    }

    public function test_outsiders_reach_nothing(): void
    {
        // A learner, an employer from elsewhere and a course reviewer: none may use any M8.2 to M8.4 route. The
        // reviewer sees the review queue, which holds nothing: this draft was never sent for review.
        foreach ([$this->user('youth'), $this->user('employer'), $this->user('learning_reviewer'), $this->user('mentor')] as $outsider) {
            $this->assertReachesNothing($outsider);
        }
        $this->assertSame(1, LearningCourse::count());
        $this->assertNothingOfTheOrganisationChanged();
    }

    /**
     * M8.11 (E2, D-265): a learner with an enrolment, a quiz attempt and a certificate of their own, in another
     * provider's courses, reaches none of this organisation's records.
     */
    public function test_a_learner_enrolled_elsewhere_reaches_nothing_of_this_organisation(): void
    {
        $this->makeTrainer();
        [, $record] = $this->publishCourse('Bookkeeping basics');
        [, $quiz] = $this->publishCourse('Pricing for profit', quiz: true);
        $learner = $this->user('youth');
        $enrolment = $this->enrolIn($record, $learner);
        foreach (collect($this->itemsOf($enrolment, $learner))->where('required', true) as $item) {
            $this->actingAsFresh($learner)->postJson("/api/v1/learning/enrolments/{$enrolment}/items/{$item['id']}/complete")->assertOk();
        }
        $this->actingAsFresh($learner)->postJson("/api/v1/learning/enrolments/{$enrolment}/certificate", ['name' => 'Mutale Banda'])->assertCreated();
        $second = $this->enrolIn($quiz, $learner);
        $quizItem = collect($this->itemsOf($second, $learner))->firstWhere('kind', 'quiz')['id'];
        $this->actingAsFresh($learner)->postJson("/api/v1/learning/enrolments/{$second}/items/{$quizItem}/attempts")->assertSuccessful();

        $this->assertReachesNothing($learner, ownRecords: true);
        $this->assertNothingOfTheOrganisationChanged();
    }

    /** Every M8 route, called by someone outside the organisation, with this organisation's ids. */
    private function assertReachesNothing(User $outsider, bool $ownRecords = false): void
    {
        foreach ($this->m8Routes() as $route) {
            $response = $this->hit($outsider, $route);
            $name = $outsider->roles->pluck('slug')->implode(',').' '.$this->method($route).' '.$route->uri();
            if ($route->uri() === 'api/v1/admin/learning/reviews' && $outsider->hasPermission('learning.review')) {
                $response->assertOk();
                $this->assertSame([], $response->json('data'), $name);
            } elseif (in_array($route->uri(), self::OPEN_TO_ALL, true) && $this->method($route) === 'GET') {
                $response->assertOk();
                if ($route->uri() === self::OPEN_TO_ALL[0]) {
                    $this->assertSame([], $response->json('data'), $name);
                    $this->assertSame([], $response->json('providers'), $name);
                } elseif ($route->uri() === 'api/v1/learning/notice-preferences') {
                    $this->assertCount(4, $response->json('data.groups'), $name); // M8.10: their own email choices
                } elseif ($ownRecords && in_array($route->uri(), ['api/v1/learning/enrolments', 'api/v1/learning/certificates'], true)) {
                    $this->assertNotEmpty($response->json('data'), $name); // only their own, checked for this organisation's name below
                } elseif (in_array($route->uri(), array_slice(self::OPEN_TO_ALL, 2), true)) {
                    $this->assertEmpty($response->json('data'), $name); // M8.6: only the caller's own enrolments, and they have none
                }
            } elseif (in_array($route->uri(), self::ANYONE_WRITES, true)) {
                $response->assertUnprocessable();
            } else {
                $this->assertContains($response->status(), [403, 404], $name);
            }
            $this->assertStringNotContainsString(self::SECRET, $response->getContent(), $name);
            $this->assertStringNotContainsString('Ndola Learning Hub', $response->getContent(), $name);
        }
    }

    private function assertNothingOfTheOrganisationChanged(): void
    {
        $this->assertSame('refused', LearningProvider::findOrFail($this->ids['provider'])->status);
        $this->assertSame(0, DB::table('organisation_member_permissions')->count());
        // Nothing of the draft changed.
        $this->assertSame(1, LearningCourse::where('provider_id', $this->ids['provider'])->count());
        $this->assertSame('Ndola Learning Hub basics', LearningCourseVersion::where('course_id', $this->ids['course'])->value('title'));
        $this->assertSame(3, LearningItem::whereHas('lesson', fn ($q) => $q->where('id', $this->ids['lesson']))->count());
        $this->assertSame([self::SECRET], LearningQuizQuestion::where('id', $this->ids['question'])->pluck('text')->all());
        $this->assertSame(2, LearningQuizOption::where('question_id', $this->ids['question'])->count());
        $this->assertSame(1, LearningVideoHost::where('name', 'YouTube')->where('active', true)->count());
    }

    public function test_a_trainer_reaches_only_their_own_record(): void
    {
        $trainer = $this->user('training_partner');
        foreach ($this->m8Routes() as $route) {
            $response = $this->hit($trainer, $route);
            $name = $this->method($route).' '.$route->uri();
            if (str_starts_with($route->uri(), 'api/v1/learning/provider') || (in_array($route->uri(), self::OPEN_TO_ALL, true) && $this->method($route) === 'GET')
                || in_array($route->uri(), self::ANYONE_WRITES, true)) {
                $this->assertLessThan(500, $response->status(), $name);
            } else {
                $this->assertContains($response->status(), [403, 404], $name);
            }
            $this->assertStringNotContainsString(self::SECRET, $response->getContent(), $name);
        }
    }
}
