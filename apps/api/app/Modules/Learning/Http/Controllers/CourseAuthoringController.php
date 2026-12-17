<?php

namespace App\Modules\Learning\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Documents\Models\Document;
use App\Modules\Documents\Services\DocumentService;
use App\Modules\Learning\Models\LearningCategory;
use App\Modules\Learning\Models\LearningCourse;
use App\Modules\Learning\Models\LearningCourse as Course;
use App\Modules\Learning\Models\LearningCourseVersion as Version;
use App\Modules\Learning\Models\LearningItem as Item;
use App\Modules\Learning\Models\LearningQuizQuestion as Question;
use App\Modules\Learning\Models\LearningVideoHost as VideoHost;
use App\Modules\Learning\Services\CourseAuthors;
use App\Modules\Learning\Services\CourseFiles;
use App\Modules\Learning\Services\CourseInstructors;
use App\Modules\Learning\Services\CourseLearners;
use App\Modules\Learning\Services\CourseReview;
use App\Modules\Learning\Services\Courses;
use App\Modules\Learning\Services\CourseStructure;
use App\Modules\Talent\Http\Requests\SaveTalentProfileRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Course authoring (M8.3 §4.3, D-228). Authors are trainers and Learning managers; assigned instructors and
 * owners read. Everyone else gets 404. All text is cleaned to plain text (C3).
 */
class CourseAuthoringController extends Controller
{
    public function __construct(
        private readonly CourseAuthors $authors,
        private readonly Courses $courses,
        private readonly CourseStructure $structure,
        private readonly CourseFiles $files,
        private readonly CourseInstructors $instructors,
        private readonly CourseReview $review,
    ) {}

    /** My courses: as a trainer, and for each organisation where I write or read; plus where I'm an instructor. */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $providers = $this->authors->providersFor($user);
        $ids = Course::whereIn('provider_id', $providers->pluck('provider.id'))->pluck('id')->merge($this->authors->instructorCourseIds($user))->unique();
        $courses = Course::with('provider')->whereIn('id', $ids)->get()
            ->map(fn (Course $c) => CoursePresenter::summary($c, $c->currentVersion(), (string) $this->authors->courseAccess($user, $c)))
            ->sortByDesc('updated_at')->values();

        return response()->json([
            'data' => $courses,
            'providers' => $providers->map(fn ($p) => [
                'id' => $p['provider']->id, 'kind' => $p['provider']->organisation_id !== null ? 'organisation' : 'trainer',
                'public_name' => $p['provider']->public_name, 'organisation_id' => $p['provider']->organisation_id,
                'status' => $p['provider']->status, 'can_create' => $p['access'] === CourseAuthors::WRITE,
            ])->values(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $this->clean($request, ['title']);
        $data = $request->validate(['provider_id' => ['required', 'uuid'], 'title' => ['required', 'string', 'min:5', 'max:120']]);
        $course = $this->courses->create($request->user(), $data['provider_id'], $data['title']);

        return response()->json(['data' => CoursePresenter::full($request->user(), $course->fresh('provider.organisation'), $this->authors)], 201);
    }

    public function show(Request $request, string $course): JsonResponse
    {
        return $this->full($request, $this->authors->readable($request->user(), $course));
    }

    /** The learner view of the draft (no revision, rights or instructor choices). */
    public function preview(Request $request, string $course): JsonResponse
    {
        $full = CoursePresenter::full($request->user(), $this->authors->readable($request->user(), $course), $this->authors);
        unset($full['version']['revision'], $full['version']['rights'], $full['instructors'], $full['read_only_reason'], $full['access']);

        return response()->json(['data' => $full, 'preview' => true]);
    }

    public function update(Request $request, string $course): JsonResponse
    {
        $this->authors->readable($request->user(), $course); // 404 before any validation for people who can't see it
        $this->clean($request, ['title', 'summary', 'prerequisites', 'language_other']);
        if (is_array($request->input('objectives'))) {
            $request->merge(['objectives' => array_values(array_filter(array_map(
                fn ($o) => is_string($o) ? SaveTalentProfileRequest::plainText(str_replace("\n", ' ', $o)) : $o, $request->input('objectives')), fn ($o) => $o !== null))]);
        }
        $data = $request->validate([
            'revision' => ['required', 'integer', 'min:1'],
            'title' => ['sometimes', 'required', 'string', 'min:5', 'max:120'],
            'summary' => ['sometimes', 'nullable', 'string', 'min:20', 'max:300'],
            'objectives' => ['sometimes', 'array', 'max:8'],
            'objectives.*' => ['string', 'max:200'],
            'category_id' => ['sometimes', 'nullable', 'uuid'],
            'level' => ['sometimes', 'nullable', Rule::in(Version::LEVELS)],
            'language' => ['sometimes', Rule::in(array_keys(Version::LANGUAGES))],
            'language_other' => ['sometimes', 'nullable', 'string', 'min:2', 'max:60'],
            'estimated_hours' => ['sometimes', 'nullable', 'numeric', 'min:0.5', 'max:200', 'multiple_of:0.5'],
            'prerequisites' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'issues' => ['sometimes', Rule::in(Version::ISSUES_OFFERED)],
            'access' => ['sometimes', Rule::in(Version::ACCESS_OFFERED)],
        ], [
            'issues.in' => 'Choose a certificate of completion, a record of completion or nothing.',
            'access.in' => 'Choose "Open to everyone" or "Only through a cohort".',
        ]);
        // M8.9 (S3, X3): only organisations run cohorts, so only their courses can be cohort-only.
        if (($data['access'] ?? null) === 'cohort' && LearningCourse::with('provider')->find($course)?->provider?->isTrainer()) {
            throw ValidationException::withMessages(['access' => 'Only organisations run cohorts, so your courses are open to everyone.']);
        }
        $revision = (int) $data['revision'];
        unset($data['revision']);
        $this->courses->updateDraft($request->user(), $course, $revision, $data);

        return $this->full($request, $this->authors->readable($request->user(), $course));
    }

    public function rights(Request $request, string $course): JsonResponse
    {
        $this->authors->readable($request->user(), $course); // 404 before any validation for people who can't see it
        $this->clean($request, ['third_party_material']);
        $data = $request->validate([
            'revision' => ['required', 'integer', 'min:1'],
            'confirmed' => ['required', 'boolean'],
            'third_party_material' => ['nullable', 'string', 'max:2000'],
        ]);
        $this->courses->rights($request->user(), $course, (int) $data['revision'], (bool) $data['confirmed'], $data['third_party_material'] ?? null);

        return $this->full($request, $this->authors->readable($request->user(), $course));
    }

    public function destroy(Request $request, string $course): Response
    {
        $this->courses->delete($request->user(), $course);

        return response()->noContent();
    }

    /* Review (M8.4) -------------------------------------------------------------------------------------- */

    /** V2: what still stops the open version being sent for review. */
    public function readiness(Request $request, string $course): JsonResponse
    {
        $version = $this->authors->readable($request->user(), $course)->currentVersion();
        $editable = $version !== null && in_array($version->status, Version::EDITABLE, true);

        return response()->json(['data' => $editable ? $this->review->readiness($version) : []]);
    }

    public function submit(Request $request, string $course): JsonResponse
    {
        $this->authors->readable($request->user(), $course); // 404 before any validation for people who can't see it
        $data = $request->validate(['revision' => ['required', 'integer', 'min:1']]);
        $this->review->submit($request->user(), $course, (int) $data['revision']);

        return $this->full($request, $this->authors->readable($request->user(), $course));
    }

    public function withdraw(Request $request, string $course): JsonResponse
    {
        $this->review->withdraw($request->user(), $course);

        return $this->full($request, $this->authors->readable($request->user(), $course));
    }

    public function startVersion(Request $request, string $course): JsonResponse
    {
        $this->review->startNewVersion($request->user(), $course);

        return $this->full($request, $this->authors->readable($request->user(), $course), 201);
    }

    public function unpublish(Request $request, string $course): JsonResponse
    {
        $this->review->unpublish($request->user(), $course);

        return $this->full($request, $this->authors->readable($request->user(), $course));
    }

    public function republish(Request $request, string $course): JsonResponse
    {
        $this->review->republish($request->user(), $course);

        return $this->full($request, $this->authors->readable($request->user(), $course));
    }

    /** The course's history for authors and instructors: steps and the reviewers' messages, signed "YTP reviewer" (V8). */
    public function history(Request $request, string $course): JsonResponse
    {
        $model = $this->authors->readable($request->user(), $course);

        return response()->json(['data' => CoursePresenter::history($model, false)]);
    }

    /** M8.6 (A11): the course's learners, first names and progress only. */
    public function learners(Request $request, string $course): JsonResponse
    {
        return response()->json(['data' => app(CourseLearners::class)->list($request->user(), $course)]);
    }

    /* Structure ------------------------------------------------------------------------------------------ */

    public function addModule(Request $request, string $course): JsonResponse
    {
        $this->authors->readable($request->user(), $course); // 404 before any validation for people who can't see it
        $this->structure->addModule($request->user(), $course, $this->part($request, true));

        return $this->full($request, $this->authors->readable($request->user(), $course), 201);
    }

    public function updateModule(Request $request, string $course, string $module): JsonResponse
    {
        $this->authors->readable($request->user(), $course); // 404 before any validation for people who can't see it
        $this->structure->updateModule($request->user(), $course, $module, $this->part($request, false));

        return $this->full($request, $this->authors->readable($request->user(), $course));
    }

    public function removeModule(Request $request, string $course, string $module): JsonResponse
    {
        $this->authors->readable($request->user(), $course); // 404 before any validation for people who can't see it
        $this->structure->removeModule($request->user(), $course, $module);

        return $this->full($request, $this->authors->readable($request->user(), $course));
    }

    public function addLesson(Request $request, string $course, string $module): JsonResponse
    {
        $this->authors->readable($request->user(), $course); // 404 before any validation for people who can't see it
        $this->structure->addLesson($request->user(), $course, $module, $this->part($request, true));

        return $this->full($request, $this->authors->readable($request->user(), $course), 201);
    }

    public function updateLesson(Request $request, string $course, string $lesson): JsonResponse
    {
        $this->authors->readable($request->user(), $course); // 404 before any validation for people who can't see it
        $this->structure->updateLesson($request->user(), $course, $lesson, $this->part($request, false));

        return $this->full($request, $this->authors->readable($request->user(), $course));
    }

    public function removeLesson(Request $request, string $course, string $lesson): JsonResponse
    {
        $this->authors->readable($request->user(), $course); // 404 before any validation for people who can't see it
        $this->structure->removeLesson($request->user(), $course, $lesson);

        return $this->full($request, $this->authors->readable($request->user(), $course));
    }

    public function addItem(Request $request, string $course, string $lesson): JsonResponse
    {
        $this->authors->readable($request->user(), $course); // 404 before any validation for people who can't see it
        $this->structure->addItem($request->user(), $course, $lesson, $this->itemData($request, true));

        return $this->full($request, $this->authors->readable($request->user(), $course), 201);
    }

    public function updateItem(Request $request, string $course, string $item): JsonResponse
    {
        $this->authors->readable($request->user(), $course); // 404 before any validation for people who can't see it
        $this->structure->updateItem($request->user(), $course, $item, $this->itemData($request, false));

        return $this->full($request, $this->authors->readable($request->user(), $course));
    }

    public function removeItem(Request $request, string $course, string $item): JsonResponse
    {
        $this->authors->readable($request->user(), $course); // 404 before any validation for people who can't see it
        $this->structure->removeItem($request->user(), $course, $item);

        return $this->full($request, $this->authors->readable($request->user(), $course));
    }

    /* Quiz questions (M8.7) ------------------------------------------------------------------------------- */

    public function addQuestion(Request $request, string $course, string $item): JsonResponse
    {
        $this->authors->readable($request->user(), $course); // 404 before any validation for people who can't see it
        $this->structure->addQuestion($request->user(), $course, $item, $this->questionData($request, true));

        return $this->full($request, $this->authors->readable($request->user(), $course), 201);
    }

    public function updateQuestion(Request $request, string $course, string $question): JsonResponse
    {
        $this->authors->readable($request->user(), $course); // 404 before any validation for people who can't see it
        $this->structure->updateQuestion($request->user(), $course, $question, $this->questionData($request, false));

        return $this->full($request, $this->authors->readable($request->user(), $course));
    }

    public function removeQuestion(Request $request, string $course, string $question): JsonResponse
    {
        $this->authors->readable($request->user(), $course); // 404 before any validation for people who can't see it
        $this->structure->removeQuestion($request->user(), $course, $question);

        return $this->full($request, $this->authors->readable($request->user(), $course));
    }

    public function orderQuestions(Request $request, string $course, string $item): JsonResponse
    {
        $this->authors->readable($request->user(), $course); // 404 before any validation for people who can't see it
        $data = $request->validate(['question_ids' => ['present', 'array', 'max:'.CourseStructure::MAX_QUESTIONS], 'question_ids.*' => ['uuid']]);
        $this->structure->reorderQuestions($request->user(), $course, $item, $data['question_ids']);

        return $this->full($request, $this->authors->readable($request->user(), $course));
    }

    public function order(Request $request, string $course): JsonResponse
    {
        $this->authors->readable($request->user(), $course); // 404 before any validation for people who can't see it
        $data = $request->validate([
            'modules' => ['present', 'array', 'max:'.CourseStructure::MAX_MODULES],
            'modules.*.id' => ['required', 'uuid'],
            'modules.*.lessons' => ['present', 'array'],
            'modules.*.lessons.*.id' => ['required', 'uuid'],
            'modules.*.lessons.*.items' => ['present', 'array'],
            'modules.*.lessons.*.items.*' => ['uuid'],
        ]);
        $this->structure->reorder($request->user(), $course, $data['modules']);

        return $this->full($request, $this->authors->readable($request->user(), $course));
    }

    /* Files and image ------------------------------------------------------------------------------------ */

    public function upload(Request $request, string $course): JsonResponse
    {
        $model = $this->authors->writable($request->user(), $course);
        $request->validate(['file' => ['required', 'file']]);
        $doc = $this->files->upload($request->user(), $model, $request->file('file'));

        return response()->json(['data' => CoursePresenter::document($doc)], 201);
    }

    public function image(Request $request, string $course): JsonResponse
    {
        $this->authors->readable($request->user(), $course); // 404 before any validation for people who can't see it
        $data = $request->validate(['document_id' => ['present', 'nullable', 'uuid']]);
        $this->courses->image($request->user(), $course, $data['document_id']);

        return $this->full($request, $this->authors->readable($request->user(), $course));
    }

    /** A 5-minute link to an item's file or the course image, for authors and assigned instructors. */
    public function fileLink(Request $request, string $course, string $document): JsonResponse
    {
        $model = $this->authors->readable($request->user(), $course);
        $doc = Document::find($document);
        abort_if($doc === null || ! $this->files->mayRead($request->user(), $doc, $this->authors), 404);
        $version = $model->currentVersion();
        $inline = Item::where('document_id', $doc->id)->value('file_mode') !== 'download' || $version?->image_document_id === $doc->id;

        return response()->json(['data' => $this->files->link($request->user(), $doc, $inline)]);
    }

    /** The file itself: a signed, 5-minute link that also needs the reader's session. */
    public function content(Request $request, string $document): StreamedResponse
    {
        $doc = Document::find($document);
        abort_if($doc === null || ! $this->files->mayRead($request->user(), $doc, $this->authors), 404);

        return app(DocumentService::class)->contentResponse($doc, $request->boolean('inline'));
    }

    /* Instructors ---------------------------------------------------------------------------------------- */

    public function setInstructors(Request $request, string $course): JsonResponse
    {
        $this->authors->readable($request->user(), $course); // 404 before any validation for people who can't see it
        $data = $request->validate(['member_ids' => ['present', 'array', 'max:50'], 'member_ids.*' => ['uuid']]);
        $this->instructors->set($request->user(), $course, $data['member_ids']);

        return $this->full($request, $this->authors->readable($request->user(), $course));
    }

    public function showMyName(Request $request, string $course): JsonResponse
    {
        $this->authors->readable($request->user(), $course); // 404 before any validation for people who can't see it
        $data = $request->validate(['show_name' => ['required', 'boolean']]);
        $this->instructors->showName($request->user(), $course, (bool) $data['show_name']);

        return $this->full($request, $this->authors->readable($request->user(), $course));
    }

    /** Options for the editor: active categories, active video hosts, languages, levels, limits. */
    public function options(): JsonResponse
    {
        return response()->json(['data' => [
            'categories' => LearningCategory::where('active', true)->ordered()->get(['id', 'name']),
            'video_hosts' => VideoHost::where('active', true)->orderBy('name')->get(['id', 'name']),
            'languages' => collect(Version::LANGUAGES)->map(fn ($name, $code) => ['code' => $code, 'name' => $name])->values(),
            'levels' => Version::LEVELS,
            'issues' => Version::ISSUES_OFFERED,
            'access' => Version::ACCESS_OFFERED,
            'limits' => ['modules' => CourseStructure::MAX_MODULES, 'lessons' => CourseStructure::MAX_LESSONS, 'items' => CourseStructure::MAX_ITEMS, 'files' => CourseFiles::MAX_FILES, 'questions' => CourseStructure::MAX_QUESTIONS, 'options' => CourseStructure::MAX_OPTIONS],
        ]]);
    }

    /* Helpers -------------------------------------------------------------------------------------------- */

    private function full(Request $request, Course $course, int $status = 200): JsonResponse
    {
        return response()->json(['data' => CoursePresenter::full($request->user(), $course, $this->authors)], $status);
    }

    /** @param list<string> $fields */
    private function clean(Request $request, array $fields): void
    {
        foreach ($fields as $field) {
            if (is_string($request->input($field))) {
                $request->merge([$field => SaveTalentProfileRequest::plainText($request->input($field))]);
            }
        }
    }

    /** @return array{title?: string, summary?: ?string} */
    private function part(Request $request, bool $create): array
    {
        $this->clean($request, ['title', 'summary']);

        return $request->validate([
            'title' => [$create ? 'required' : 'sometimes', 'string', 'min:2', 'max:120'],
            'summary' => ['sometimes', 'nullable', 'string', 'max:500'],
        ]);
    }

    /** @return array<string, mixed> */
    private function itemData(Request $request, bool $create): array
    {
        $this->clean($request, ['title', 'body', 'summary']);
        if (is_string($request->input('url'))) {
            $request->merge(['url' => trim($request->input('url'))]);
        }

        return $request->validate([
            'kind' => [$create ? 'required' : 'prohibited', Rule::in(Item::KINDS)],
            'title' => [$create ? 'required' : 'sometimes', 'string', 'min:2', 'max:120'],
            'required' => ['sometimes', 'boolean'],
            'body' => ['sometimes', 'nullable', 'string', 'max:20000'],
            'document_id' => ['sometimes', 'nullable', 'uuid'],
            'file_mode' => ['sometimes', Rule::in(['view', 'download'])],
            'url' => ['sometimes', 'nullable', 'string', 'max:500'],
            'summary' => ['sometimes', 'nullable', 'string', 'max:2000', Rule::when($request->input('kind') === 'video', ['min:20'])],
            // M8.7 K4, K5, K11.
            'pass_mark' => ['sometimes', 'integer', 'between:50,100'],
            'max_attempts' => ['sometimes', 'nullable', 'integer', 'between:1,10'],
            'is_final' => ['sometimes', 'boolean'],
        ], [
            'kind.prohibited' => 'An item\'s kind can\'t change. Remove it and add a new one.',
            'pass_mark.between' => 'The pass mark is between 50 and 100 %.',
            'max_attempts.between' => 'Allow between 1 and 10 attempts, or any number.',
        ]);
    }

    /** @return array<string, mixed> M8.7 K1, K2: a question with its options */
    private function questionData(Request $request, bool $create): array
    {
        $this->clean($request, ['text', 'explanation']);
        if (is_array($request->input('options'))) {
            $request->merge(['options' => array_map(fn ($o) => is_array($o) && is_string($o['text'] ?? null)
                ? [...$o, 'text' => SaveTalentProfileRequest::plainText($o['text'])] : $o, $request->input('options'))]);
        }

        return $request->validate([
            'kind' => [$create ? 'required' : 'prohibited', Rule::in(Question::KINDS)],
            'text' => [$create ? 'required' : 'sometimes', 'string', 'min:1', 'max:1000'],
            'explanation' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'options' => [$create ? 'required' : 'sometimes', 'array', 'max:'.CourseStructure::MAX_OPTIONS],
            'options.*.text' => ['nullable', 'string', 'max:300'],
            'options.*.is_correct' => ['sometimes', 'boolean'],
        ], [
            'kind.prohibited' => 'A question\'s type can\'t change. Remove it and add a new one.',
            'text.required' => 'Write the question.',
            'options.max' => 'Give at most '.CourseStructure::MAX_OPTIONS.' options.',
        ]);
    }
}
