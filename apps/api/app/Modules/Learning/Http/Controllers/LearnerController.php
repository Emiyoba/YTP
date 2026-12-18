<?php

namespace App\Modules\Learning\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Documents\Models\Document;
use App\Modules\Learning\Models\LearningCourse as Course;
use App\Modules\Learning\Models\LearningEnrolment as Enrolment;
use App\Modules\Learning\Models\LearningHiddenItem;
use App\Modules\Learning\Services\Certificates;
use App\Modules\Learning\Services\CourseAuthors;
use App\Modules\Learning\Services\CourseFiles;
use App\Modules\Learning\Services\Enrolments;
use App\Modules\Learning\Services\Quizzes;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Taking courses (M8.6, D-243): enrol, My learning, the learning view, marks, withdraw and file links. Only the learner
 * reaches their own enrolment; anyone else gets 404.
 */
class LearnerController extends Controller
{
    public function __construct(private readonly Enrolments $enrolments, private readonly CourseFiles $files) {}

    public function enrol(Request $request, string $slug): JsonResponse
    {
        $enrolment = $this->enrolments->enrol($request->user(), $slug);

        return response()->json(['data' => $this->full($enrolment->fresh(['course.provider', 'version']))], $enrolment->wasRecentlyCreated ? 201 : 200);
    }

    /** The learner's place on this course, if any (for the course page). */
    public function forCourse(Request $request, string $slug): JsonResponse
    {
        $course = Course::where('slug', $slug)->first();
        $enrolment = $course === null ? null : $this->enrolments->current($request->user(), $course->id);
        $enrolment?->loadMissing(['course.provider', 'version']);

        return response()->json(['data' => $enrolment === null ? null : $this->summary($enrolment)]);
    }

    public function index(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->enrolments->mine($request->user())->map(fn (Enrolment $e) => $this->summary($e))->values()->all()]);
    }

    public function show(Request $request, string $enrolment): JsonResponse
    {
        return response()->json(['data' => $this->full($this->enrolments->own($request->user(), $enrolment))]);
    }

    public function complete(Request $request, string $enrolment, string $item): JsonResponse
    {
        return response()->json(['data' => $this->full($this->enrolments->complete($request->user(), $enrolment, $item)->fresh(['course.provider', 'version']))]);
    }

    public function undo(Request $request, string $enrolment, string $item): JsonResponse
    {
        return response()->json(['data' => $this->full($this->enrolments->undo($request->user(), $enrolment, $item)->fresh(['course.provider', 'version']))]);
    }

    public function withdraw(Request $request, string $enrolment): JsonResponse
    {
        return response()->json(['data' => $this->full($this->enrolments->withdraw($request->user(), $enrolment)->fresh(['course.provider', 'version']))]);
    }

    /** A12: a 5-minute link to a file of the learner's pinned version. */
    public function fileLink(Request $request, string $enrolment, string $item): JsonResponse
    {
        $model = $this->enrolments->own($request->user(), $enrolment);
        $row = $this->enrolments->items($model->version_id)->firstWhere('id', $item);
        abort_if($row === null || $row->kind !== 'file' || $row->document_id === null, 404);
        abort_if(LearningHiddenItem::where('item_id', $row->id)->exists(), 409, 'YTP has hidden this item.'); // M8.10 (N8)
        $doc = Document::find($row->document_id);
        abort_if($doc === null || ! $this->files->mayRead($request->user(), $doc, app(CourseAuthors::class)), 404);

        return response()->json(['data' => $this->files->link($request->user(), $doc, $row->file_mode !== 'download')]);
    }

    /* Quizzes (M8.7) ---------------------------------------------------------------------------------------- */

    /** K5, K8: start an attempt, or carry on with the open one. */
    public function startQuiz(Request $request, string $enrolment, string $item): JsonResponse
    {
        $quizzes = app(Quizzes::class);
        $attempt = $quizzes->start($request->user(), $enrolment, $item);

        return response()->json(['data' => $quizzes->view($quizzes->own($request->user(), $enrolment, $attempt->id))], $attempt->wasRecentlyCreated ? 201 : 200);
    }

    public function attempt(Request $request, string $enrolment, string $attempt): JsonResponse
    {
        $quizzes = app(Quizzes::class);

        return response()->json(['data' => $quizzes->view($quizzes->own($request->user(), $enrolment, $attempt))]);
    }

    /** K10: the options chosen for one question, saved as the learner goes. */
    public function answer(Request $request, string $enrolment, string $attempt, string $question): JsonResponse
    {
        $quizzes = app(Quizzes::class);
        $quizzes->own($request->user(), $enrolment, $attempt); // 404 before any validation for people who can't see it
        $data = $request->validate(['option_ids' => ['present', 'array', 'max:8'], 'option_ids.*' => ['uuid']]);
        $quizzes->answer($request->user(), $enrolment, $attempt, $question, $data['option_ids']);

        return response()->json(['data' => $quizzes->view($quizzes->own($request->user(), $enrolment, $attempt))]);
    }

    public function submit(Request $request, string $enrolment, string $attempt): JsonResponse
    {
        $quizzes = app(Quizzes::class);
        $quizzes->submit($request->user(), $enrolment, $attempt);

        return response()->json(['data' => $quizzes->view($quizzes->own($request->user(), $enrolment, $attempt))]);
    }

    /** @return array{certificate: array<string, mixed>|null, can_get: ?string} */
    private function certificate(Enrolment $e): array
    {
        $certificates = app(Certificates::class);
        $current = $certificates->current($e);

        return ['certificate' => $certificates->brief($current), 'can_get' => $current === null ? $certificates->offered($e) : null];
    }

    /** @return array<string, mixed> one course in My learning */
    private function summary(Enrolment $e): array
    {
        $p = $this->enrolments->progress($e);

        return [
            'id' => $e->id, 'status' => $e->status, 'access' => $this->enrolments->access($e),
            'course' => ['slug' => $e->course->slug, 'title' => $e->version->title, 'provider' => $e->course->provider->public_name],
            'version_no' => $e->version->version_no, 'newer_version_no' => $this->enrolments->newerVersion($e),
            'progress' => ['done' => $p['done'], 'required' => $p['required'], 'percent' => $p['percent']],
            'continue_item_id' => $this->enrolments->continueItem($e),
            'enrolled_at' => $e->enrolled_at->toIso8601ZuluString(), 'completed_at' => $e->completed_at?->toIso8601ZuluString(),
            'withdrawn_at' => $e->withdrawn_at?->toIso8601ZuluString(), 'access_ends_at' => $e->access_ends_at?->toIso8601ZuluString(),
            'last_activity_at' => $e->last_activity_at?->toIso8601ZuluString(),
            // M8.8 (L1, L12): what the learner can get and what they have.
            ...$this->certificate($e),
        ];
    }

    /**
     * @return array<string, mixed> the learning view: content only while the learner has access (A9, A10); otherwise
     *                              the outline, so the record stays readable
     */
    private function full(Enrolment $e): array
    {
        $summary = $this->summary($e);
        $content = CoursePresenter::content($e->version);
        $open = $summary['access'] === Enrolments::FULL;
        $quizzes = app(Quizzes::class)->states($e);
        $v = $content['version'];

        return [
            ...$summary,
            'done_item_ids' => $this->enrolments->progress($e)['done_ids'],
            // M8.10 (N6): what the learner can report from here.
            'report_targets' => ['course_id' => $e->course_id, 'provider_id' => $e->course->provider_id],
            'default_name' => app(Certificates::class)->defaultName($e->user),
            'version' => [
                'title' => $v['title'], 'summary' => $v['summary'], 'objectives' => $v['objectives'], 'category' => $v['category'],
                'level' => $v['level'], 'language' => $v['language'], 'language_other' => $v['language_other'],
                'estimated_hours' => $v['estimated_hours'], 'prerequisites' => $v['prerequisites'],
            ],
            'modules' => collect($content['modules'])->map(fn (array $m) => [
                'id' => $m['id'], 'title' => $m['title'], 'summary' => $m['summary'],
                'lessons' => collect($m['lessons'])->map(fn (array $l) => [
                    'id' => $l['id'], 'title' => $l['title'], 'summary' => $l['summary'],
                    'items' => collect($l['items'])->map(fn (array $i) => [...($open ? $this->learnerItem($i) : [
                        'id' => $i['id'], 'kind' => $i['kind'], 'title' => $i['title'], 'required' => $i['required'],
                    ]), 'quiz' => $quizzes[$i['id']] ?? null])->all(),
                ])->all(),
            ])->all(),
        ];
    }

    /** @param array<string, mixed> $i @return array<string, mixed> an item as a learner sees it: no document ids */
    private function learnerItem(array $i): array
    {
        // M8.10 (N8): a hidden item shows only that YTP hid it; it can still be marked done.
        if ($i['hidden_by_ytp'] ?? false) {
            return ['id' => $i['id'], 'kind' => $i['kind'], 'title' => $i['title'], 'required' => $i['required'], 'hidden_by_ytp' => true,
                'body' => null, 'file' => null, 'url' => null, 'video_host' => null, 'summary' => null];
        }

        return [
            'hidden_by_ytp' => false,
            'id' => $i['id'], 'kind' => $i['kind'], 'title' => $i['title'], 'required' => $i['required'], 'body' => $i['body'],
            'file' => $i['file'] === null ? null : ['name' => $i['file']['name'] ?? null, 'extension' => $i['file']['extension'] ?? null, 'size_bytes' => $i['file']['size_bytes'] ?? null, 'mode' => $i['file']['mode'], 'available' => ($i['file']['scan_status'] ?? null) === 'clean'],
            'url' => $i['url'], 'video_host' => $i['video_host']['name'] ?? null, 'summary' => $i['summary'],
        ];
    }
}
