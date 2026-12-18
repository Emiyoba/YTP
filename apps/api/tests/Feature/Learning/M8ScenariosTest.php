<?php

namespace Tests\Feature\Learning;

use App\Modules\Learning\Models\LearningCategory;
use App\Modules\Learning\Models\LearningCourse;
use App\Modules\Talent\Models\TalentProfile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Documents\DocumentsTestCase;

/**
 * M8.11 scenarios not covered by a single stage (M8_11_PLAN E5, D-265): oversized course files, expired file links,
 * script in text lessons, and learning never changing a talent profile's visibility.
 */
class M8ScenariosTest extends DocumentsTestCase
{
    use PublishesCourses;

    private const SCRIPT = '<script>alert("x")</script><img src=x onerror=alert(1)> Books show where money goes.';

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->makeTrainer();
    }

    /** A published course with a required text item holding script, and a required downloadable file. */
    private function publishWithFile(): string
    {
        $t = $this->trainer;
        $course = $this->actingAsFresh($t)->postJson(self::AUTHORING.'/courses', ['provider_id' => $this->providerId(), 'title' => 'Cash books'])->assertCreated()->json('data.id');
        $this->actingAsFresh($t)->putJson($this->courseUrl($course, '/draft'), [
            'revision' => 1, 'summary' => 'Keep simple books for a market stall.', 'objectives' => ['Record sales'], 'issues' => 'record',
            'category_id' => LearningCategory::where('active', true)->value('id'), 'level' => 'beginner', 'estimated_hours' => 2,
        ])->assertOk();
        $module = $this->actingAsFresh($t)->postJson($this->courseUrl($course, '/modules'), ['title' => 'Getting started'])->assertCreated()->json('data.modules.0.id');
        $lesson = $this->actingAsFresh($t)->postJson($this->courseUrl($course, "/modules/{$module}/lessons"), ['title' => 'Why keep books'])->assertCreated()->json('data.modules.0.lessons.0.id');
        $this->actingAsFresh($t)->postJson($this->courseUrl($course, "/lessons/{$lesson}/items"), ['kind' => 'text', 'title' => 'Welcome', 'body' => self::SCRIPT, 'required' => true])->assertCreated();
        $doc = $this->upload($course, 'cash-book.pdf', $this->pdfBytes('Cash book'))->assertCreated()->json('data.document_id');
        $this->actingAsFresh($t)->postJson($this->courseUrl($course, "/lessons/{$lesson}/items"), ['kind' => 'file', 'title' => 'Cash book', 'document_id' => $doc, 'file_mode' => 'download', 'required' => true])->assertCreated();
        $this->submitAndApprove($course);

        return LearningCourse::findOrFail($course)->slug;
    }

    private function upload(string $course, string $name, string $bytes): TestResponse
    {
        return $this->actingAsFresh($this->trainer)->post($this->courseUrl($course, '/files'), ['file' => $this->file($name, $bytes)], ['Accept' => 'application/json']);
    }

    public function test_a_file_over_5_mb_never_becomes_a_course_file(): void
    {
        $course = $this->actingAsFresh($this->trainer)->postJson(self::AUTHORING.'/courses', ['provider_id' => $this->providerId(), 'title' => 'Big files'])->assertCreated()->json('data.id');
        $big = $this->pdfBytes('Large');
        $big .= str_repeat(' ', 5 * 1024 * 1024 + 1 - strlen($big));
        $this->upload($course, 'large.pdf', $big)->assertUnprocessable()->assertJsonValidationErrors('file');
        $this->assertSame(0, DB::table('documents')->where('purpose', 'learning')->count());

        // Exactly 5 MB is still accepted (D-039).
        $edge = substr($big, 0, 5 * 1024 * 1024);
        $this->upload($course, 'edge.pdf', $edge)->assertCreated();
    }

    public function test_a_file_link_stops_working_when_it_expires(): void
    {
        $slug = $this->publishWithFile();
        $learner = $this->user('youth');
        $enrolment = $this->enrolIn($slug, $learner);
        $file = collect($this->itemsOf($enrolment, $learner))->firstWhere('kind', 'file')['id'];
        $link = $this->actingAsFresh($learner)->postJson("/api/v1/learning/enrolments/{$enrolment}/items/{$file}/file-link")->assertOk();
        $url = $link->json('data.url');
        $this->assertEqualsWithDelta(now()->addMinutes(5)->timestamp, strtotime($link->json('data.expires_at')), 2);

        $this->actingAsFresh($learner)->get($url)->assertOk();
        $this->travel(5)->minutes();
        $this->travel(1)->seconds();
        $this->actingAsFresh($learner)->get($url)->assertForbidden();
        // A tampered link fails too.
        $this->travelBack();
        $this->actingAsFresh($learner)->get(str_replace('inline=0', 'inline=1', $url))->assertForbidden();
    }

    public function test_script_in_a_text_lesson_is_kept_and_returned_as_plain_text(): void
    {
        $slug = $this->publishWithFile();
        $learner = $this->user('youth');
        $enrolment = $this->enrolIn($slug, $learner);
        $text = collect($this->itemsOf($enrolment, $learner))->firstWhere('kind', 'text');
        // Stored and returned exactly as written: nothing is turned into HTML on the server, and the web shows the
        // body as text (React escapes it; no learning component uses dangerouslySetInnerHTML).
        $this->assertSame(self::SCRIPT, $text['body']);
        $this->assertSame(self::SCRIPT, DB::table('learning_items')->where('kind', 'text')->where('title', 'Welcome')->value('body'));
        $response = $this->actingAsFresh($learner)->getJson("/api/v1/learning/enrolments/{$enrolment}");
        $this->assertStringStartsWith('application/json', $response->headers->get('Content-Type'));
    }

    public function test_learning_never_changes_a_talent_profiles_visibility(): void
    {
        $slug = $this->publishWithFile();
        $open = $this->user('youth');
        $this->saveProfile($open)->assertSuccessful();
        $this->actingAsFresh($open)->grantConsent()->assertOk();
        $private = $this->user('youth');
        $this->saveProfile($private)->assertSuccessful();
        $before = TalentProfile::whereIn('user_id', [$open->id, $private->id])->orderBy('user_id')->get(['user_id', 'visibility', 'updated_at'])->toArray();
        $this->assertEqualsCanonicalizing(['discoverable', 'private'], array_column($before, 'visibility'));
        $consents = DB::table('consent_records')->count();

        foreach ([$open, $private] as $learner) {
            $enrolment = $this->enrolIn($slug, $learner);
            foreach (collect($this->itemsOf($enrolment, $learner))->where('required', true) as $item) {
                $this->actingAsFresh($learner)->postJson("/api/v1/learning/enrolments/{$enrolment}/items/{$item['id']}/complete")->assertOk();
            }
            $certificate = $this->actingAsFresh($learner)->postJson("/api/v1/learning/enrolments/{$enrolment}/certificate", ['name' => 'Mutale Banda'])->assertCreated()->json('data.id');
            $this->actingAsFresh($learner)->postJson("/api/v1/learning/certificates/{$certificate}/profile")->assertOk();
            $this->actingAsFresh($learner)->postJson("/api/v1/learning/enrolments/{$enrolment}/withdraw");
        }

        $this->assertSame(
            array_map(fn ($p) => [$p['user_id'], $p['visibility']], $before),
            TalentProfile::whereIn('user_id', [$open->id, $private->id])->orderBy('user_id')->get(['user_id', 'visibility'])->map(fn ($p) => [$p->user_id, $p->visibility])->all(),
        );
        $this->assertSame($consents, DB::table('consent_records')->count());
    }
}
