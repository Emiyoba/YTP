<?php

namespace Tests\Feature\Learning;

use App\Models\User;
use App\Modules\Learning\Models\LearningCategory;
use App\Modules\Learning\Models\LearningCourse;
use App\Modules\Learning\Models\LearningCourseVersion;
use App\Modules\Learning\Models\LearningProvider;
use App\Modules\Learning\Services\Providers;
use Illuminate\Database\QueryException;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Tests\Feature\Documents\DocumentsTestCase;

/** M8.5 (M8_5_PLAN, D-238): the public Learning Centre catalogue. */
class CatalogueTest extends DocumentsTestCase
{
    private const API = '/api/v1/learning/authoring';

    private const ADMIN = '/api/v1/admin/learning/reviews';

    private const PUBLIC = '/api/v1/public/learning';

    private const CHECKLIST = ['accurate' => true, 'safe' => true, 'no_collection' => true, 'fits' => true, 'summaries' => true, 'rights' => true];

    /** Words that must never reach a public answer (B6, B7). */
    private const PRIVATE = ['Books show where money goes.', 'cash-book.pdf', 'vimeo.com', 'Internal reviewer note', 'trainer@'];

    private User $trainer;

    private User $reviewer;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->trainer = $this->user('training_partner');
        $this->trainer->forceFill(['email' => 'trainer@example.org'])->save();
        $this->actingAsFresh($this->trainer)->postJson('/api/v1/learning/provider', ['public_name' => 'Mwila Phiri Training', 'about' => 'Bookkeeping for traders since 2015.'])->assertCreated();
        $this->reviewer = $this->user('learning_reviewer');
    }

    private function provider(): LearningProvider
    {
        return LearningProvider::where('user_id', $this->trainer->id)->firstOrFail();
    }

    private function c(string $course, string $path = ''): string
    {
        return self::API."/courses/{$course}{$path}";
    }

    /** A complete course, with a file, a video and a reviewer message, published. Returns the course id. */
    private function published(string $title, array $page = [], bool $extras = false): string
    {
        $t = $this->trainer;
        $course = $this->actingAsFresh($t)->postJson(self::API.'/courses', ['provider_id' => $this->provider()->id, 'title' => $title])->assertCreated()->json('data.id');
        $this->actingAsFresh($t)->putJson($this->c($course, '/draft'), $page + [
            'revision' => 1, 'summary' => 'Keep simple books for a market stall and see your profit.', 'objectives' => ['Record sales'],
            'category_id' => LearningCategory::where('active', true)->ordered()->value('id'), 'level' => 'beginner', 'estimated_hours' => 2,
        ])->assertOk();
        $module = $this->actingAsFresh($t)->postJson($this->c($course, '/modules'), ['title' => 'Getting started'])->assertCreated()->json('data.modules.0.id');
        $lesson = $this->actingAsFresh($t)->postJson($this->c($course, "/modules/{$module}/lessons"), ['title' => 'Why keep books'])->assertCreated()->json('data.modules.0.lessons.0.id');
        $this->actingAsFresh($t)->postJson($this->c($course, "/lessons/{$lesson}/items"), ['kind' => 'text', 'title' => 'Welcome', 'body' => 'Books show where money goes.', 'required' => true])->assertCreated();
        if ($extras) {
            $doc = $this->document($t, ['purpose' => 'learning', 'original_name' => 'cash-book.pdf', 'scan_status' => 'clean', 'scanned_at' => now()])->id;
            $this->actingAsFresh($t)->postJson($this->c($course, "/lessons/{$lesson}/items"), ['kind' => 'file', 'title' => 'Cash book', 'document_id' => $doc, 'file_mode' => 'download'])->assertCreated();
            $this->actingAsFresh($t)->postJson($this->c($course, "/lessons/{$lesson}/items"), ['kind' => 'video', 'title' => 'A tour', 'url' => 'https://vimeo.com/76979871', 'summary' => 'A five-minute tour of a simple cash book.'])->assertCreated();
        }
        $this->publish($course, $extras ? 'Internal reviewer note: clear and useful.' : null);

        return $course;
    }

    private function publish(string $course, ?string $message = null): void
    {
        $t = $this->trainer;
        $revision = $this->actingAsFresh($t)->getJson($this->c($course))->json('data.version.revision');
        $this->actingAsFresh($t)->putJson($this->c($course, '/rights'), ['revision' => $revision, 'confirmed' => true])->assertOk();
        $revision = $this->actingAsFresh($t)->getJson($this->c($course))->json('data.version.revision');
        $version = $this->actingAsFresh($t)->postJson($this->c($course, '/submit'), ['revision' => $revision])->assertOk()->json('data.version.id');
        $this->actingAsFresh($this->reviewer)->postJson(self::ADMIN."/{$version}/claim")->assertOk();
        $this->actingAsFresh($this->reviewer)->postJson(self::ADMIN."/{$version}/approve", ['checklist' => self::CHECKLIST, 'message' => $message])->assertOk();
    }

    private function slug(string $course): string
    {
        return LearningCourse::findOrFail($course)->slug;
    }

    /** @return list<string> the titles a signed-out visitor sees for these filters */
    private function titles(array $query = []): array
    {
        $this->resetRateLimits();
        $this->flushSession();
        $this->freshRequestGuards();

        return $this->getJson(self::PUBLIC.'/courses?'.http_build_query($query))->assertOk()->json('data.*.title');
    }

    public function test_only_published_courses_of_approved_providers_are_listed(): void
    {
        $this->assertSame([], $this->titles());
        $live = $this->published('Bookkeeping basics');
        // A draft and a course with YTP are not listed (B2).
        $this->actingAsFresh($this->trainer)->postJson(self::API.'/courses', ['provider_id' => $this->provider()->id, 'title' => 'Draft course'])->assertCreated();
        $this->assertSame(['Bookkeeping basics'], $this->titles());

        // A new version replaces the old one only once it is published.
        $this->actingAsFresh($this->trainer)->postJson($this->c($live, '/versions'))->assertCreated();
        $revision = $this->actingAsFresh($this->trainer)->getJson($this->c($live))->json('data.version.revision');
        $this->actingAsFresh($this->trainer)->putJson($this->c($live, '/draft'), ['revision' => $revision, 'title' => 'Bookkeeping basics, second edition'])->assertOk();
        $this->assertSame(['Bookkeeping basics'], $this->titles());
        $this->publish($live);
        $this->assertSame(['Bookkeeping basics, second edition'], $this->titles());

        // Unpublished: gone, and the old link says so (B11); published again: back.
        $this->actingAsFresh($this->trainer)->postJson($this->c($live, '/unpublish'))->assertOk();
        $this->assertSame([], $this->titles());
        $this->getJson(self::PUBLIC.'/courses/'.$this->slug($live))->assertNotFound()->assertJsonPath('message', "This course isn't available on YTP at the moment.");
        $this->actingAsFresh($this->trainer)->postJson($this->c($live, '/republish'))->assertOk();
        $this->assertSame(['Bookkeeping basics, second edition'], $this->titles());

        // A suspended provider's courses are hidden and come back on reinstatement (V12); a withdrawn one's go.
        $staff = $this->user('super_admin');
        app(Providers::class)->suspend($staff, $this->provider()->id, 'Checking a complaint about this provider.');
        $this->assertSame([], $this->titles());
        $this->getJson(self::PUBLIC.'/courses/'.$this->slug($live))->assertNotFound();
        app(Providers::class)->reinstate($staff, $this->provider()->id);
        $this->assertSame(['Bookkeeping basics, second edition'], $this->titles());
        DB::table('learning_courses')->where('id', $live)->update(['status' => 'suspended']);
        $this->assertSame([], $this->titles());
    }

    public function test_search_filters_and_order(): void
    {
        $this->published('Bookkeeping basics');
        $this->travel(1)->minutes();
        $this->published('Selling online', ['summary' => 'Take orders on WhatsApp and deliver safely.', 'level' => 'intermediate', 'estimated_hours' => 12, 'language' => 'bem']);
        $this->travel(1)->minutes();
        $this->published('Customer care', ['summary' => 'Treat customers well and they come back.', 'estimated_hours' => 1.5]);

        $this->assertSame(['Customer care', 'Selling online', 'Bookkeeping basics'], $this->titles(), 'newest first');
        $this->assertSame(['Selling online'], $this->titles(['q' => 'whatsapp orders']));
        $this->assertSame(['Bookkeeping basics'], $this->titles(['q' => 'bookkeeping']));
        $this->assertCount(3, $this->titles(['q' => 'Mwila Phiri']), 'the provider name matches too');
        $this->assertSame(['Selling online'], $this->titles(['level' => 'intermediate']));
        $this->assertSame(['Selling online'], $this->titles(['language' => 'bem']));
        $this->assertSame(['Customer care'], $this->titles(['length' => 'short']));
        $this->assertSame(['Bookkeeping basics'], $this->titles(['length' => 'medium']));
        $this->assertSame(['Selling online'], $this->titles(['length' => 'long']));
        $this->assertCount(3, $this->titles(['provider_type' => 'trainer']));
        $this->assertSame([], $this->titles(['provider_type' => 'organisation']));
        $category = LearningCategory::where('active', true)->ordered()->firstOrFail();
        $this->assertCount(3, $this->titles(['category' => $category->slug]));
        $this->assertSame([], $this->titles(['category' => 'no-such-category']));
        $this->assertSame([], $this->titles(['q' => 'bookkeeping', 'level' => 'intermediate']));

        $this->getJson(self::PUBLIC.'/courses?level=expert')->assertJsonValidationErrors('level');
        $this->getJson(self::PUBLIC.'/courses?length=forever')->assertJsonValidationErrors('length');
        $res = $this->getJson(self::PUBLIC.'/courses')->assertOk();
        $this->assertSame(['current_page' => 1, 'last_page' => 1, 'total' => 3], $res->json('meta'));
        $this->assertSame(3, collect($res->json('categories'))->firstWhere('slug', $category->slug)['courses']);
        $this->assertSame(0, collect($this->getJson(self::PUBLIC.'/categories')->json('data'))->where('slug', '!=', $category->slug)->sum('courses'));
    }

    public function test_the_course_page_shows_an_outline_and_nothing_private(): void
    {
        $course = $this->published('Bookkeeping basics', [], extras: true);
        $slug = $this->slug($course);
        $page = $this->getJson(self::PUBLIC."/courses/{$slug}")->assertOk();
        $page->assertJsonPath('data.title', 'Bookkeeping basics')->assertJsonPath('data.provider.name', 'Mwila Phiri Training')
            ->assertJsonPath('data.provider.about', 'Bookkeeping for traders since 2015.')->assertJsonPath('data.provider.kind', 'trainer')
            ->assertJsonPath('data.provider.organisation_id', null)->assertJsonPath('data.objectives', ['Record sales'])
            ->assertJsonPath('data.outline.0.title', 'Getting started')->assertJsonPath('data.outline.0.lessons.0.title', 'Why keep books')
            ->assertJsonPath('data.outline.0.lessons.0.items', ['text' => 1, 'file' => 1, 'video' => 1])
            ->assertJsonPath('data.outline.0.lessons.0.required', 3)->assertJsonPath('data.awards', 'none');

        $answers = [
            $page->getContent(),
            $this->getJson(self::PUBLIC.'/courses?q=bookkeeping')->getContent(),
            $this->getJson(self::PUBLIC.'/categories')->getContent(),
            $this->getJson(self::PUBLIC.'/sitemap-entries')->getContent(),
        ];
        foreach ($answers as $body) {
            foreach ([...self::PRIVATE, $this->trainer->id, $this->trainer->last_name, $this->reviewer->first_name, 'search_vector', 'document_id', 'rights', 'issues', 'instructors', 'history'] as $secret) {
                $this->assertStringNotContainsString($secret, $body);
            }
        }
        $this->assertSame([['slug' => $slug]], collect($this->getJson(self::PUBLIC.'/sitemap-entries')->json('courses'))->map(fn ($e) => ['slug' => $e['slug']])->all());
        $this->getJson(self::PUBLIC.'/courses/no-such-course')->assertNotFound();
    }

    public function test_course_images_are_public_only_for_the_published_version(): void
    {
        $course = $this->published('Bookkeeping basics');
        $slug = $this->slug($course);
        $this->get(self::PUBLIC."/courses/{$slug}/image")->assertNotFound();

        // A new version's image is not public until that version is published.
        $this->actingAsFresh($this->trainer)->postJson($this->c($course, '/versions'))->assertCreated();
        $png = $this->actingAsFresh($this->trainer)->post($this->c($course, '/files'), ['file' => $this->file('cover.png', $this->pngBytes())], ['Accept' => 'application/json'])->assertCreated()->json('data.document_id');
        DB::table('documents')->where('id', $png)->update(['scan_status' => 'clean', 'scanned_at' => now()]);
        $this->actingAsFresh($this->trainer)->putJson($this->c($course, '/image'), ['document_id' => $png])->assertOk();
        $this->get(self::PUBLIC."/courses/{$slug}/image")->assertNotFound();
        $this->publish($course);
        $this->assertTrue($this->getJson(self::PUBLIC."/courses/{$slug}")->json('data.has_image'));
        $image = $this->get(self::PUBLIC."/courses/{$slug}/image")->assertOk();
        $image->assertHeader('Content-Type', 'image/png')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString('sandbox', (string) $image->headers->get('Content-Security-Policy'));

        // An image that is no longer usable is not served.
        DB::table('documents')->where('id', $png)->update(['deleted_at' => now(), 'storage_key' => null]);
        $this->get(self::PUBLIC."/courses/{$slug}/image")->assertNotFound();
    }

    public function test_search_column_and_frozen_versions(): void
    {
        $course = $this->published('Bookkeeping basics');
        $version = LearningCourseVersion::where('course_id', $course)->firstOrFail();
        $this->assertTrue((bool) DB::scalar("SELECT search_vector @@ websearch_to_tsquery('english', 'bookkeeping') FROM learning_course_versions WHERE id = ?", [$version->id]));
        $this->assertArrayNotHasKey('search_vector', $version->toArray());
        // Status moves still work with the generated column (unpublish, publish again), and frozen fields still can't change.
        $this->actingAsFresh($this->trainer)->postJson($this->c($course, '/unpublish'))->assertOk();
        $this->actingAsFresh($this->trainer)->postJson($this->c($course, '/republish'))->assertOk();
        try {
            DB::transaction(fn () => DB::table('learning_course_versions')->where('id', $version->id)->update(['title' => 'Changed in place']));
            $this->fail('A frozen version changed.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('frozen', $e->getMessage());
        }
    }

    public function test_public_routes_answer_signed_out_and_are_rate_limited(): void
    {
        $routes = collect(Route::getRoutes()->getRoutes())->filter(fn (RoutingRoute $r) => str_starts_with($r->uri(), 'api/v1/public/learning'))->values();
        $this->assertSame(5, $routes->count());
        $slug = $this->slug($this->published('Bookkeeping basics'));
        foreach (['courses', "courses/{$slug}", 'categories', 'sitemap-entries'] as $path) {
            $this->resetRateLimits();
            $this->getJson(self::PUBLIC."/{$path}")->assertOk();
        }
        $this->resetRateLimits();
        for ($i = 0; $i < 60; $i++) {
            $this->getJson(self::PUBLIC.'/categories')->assertOk();
        }
        $this->getJson(self::PUBLIC.'/categories')->assertStatus(429);
    }
}
