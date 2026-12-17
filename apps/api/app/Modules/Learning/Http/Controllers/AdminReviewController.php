<?php

namespace App\Modules\Learning\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Documents\Models\Document;
use App\Modules\Learning\Models\LearningCourseVersion as Version;
use App\Modules\Learning\Models\LearningReview as Review;
use App\Modules\Learning\Services\CourseAuthors;
use App\Modules\Learning\Services\CourseFiles;
use App\Modules\Learning\Services\Reviews;
use App\Modules\Learning\Services\VersionDiff;
use App\Modules\Talent\Http\Requests\SaveTalentProfileRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Course reviews for Learning Reviewers (M8.4 §4.3, D-233): the queue, one version with everything a reviewer
 * needs, and the moves. Route-level `learning.review`; each move also checks the conflict rule (V6).
 */
class AdminReviewController extends Controller
{
    public function __construct(private readonly Reviews $reviews, private readonly CourseFiles $files) {}

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json([
            'data' => $this->reviews->queue()->map(function (Version $v) use ($user) {
                $open = $this->reviews->openReview($v);

                return [
                    'id' => $v->id, 'course_id' => $v->course_id, 'title' => $v->title, 'version_no' => $v->version_no, 'status' => $v->status,
                    'is_new' => $v->based_on_version_id === null, 'submitted_at' => $v->submitted_at?->toIso8601ZuluString(),
                    'decided_at' => $v->decided_at?->toIso8601ZuluString(),
                    'provider' => CoursePresenter::provider($v->course),
                    'paused' => $v->course->provider->status !== 'approved',
                    'reviewer' => $open?->reviewer?->full_name, 'mine' => $open !== null && $open->reviewer_id === $user->id,
                    'conflict' => $this->reviews->conflict($user, $v->course),
                ];
            })->values(),
            'checklist' => collect(Review::CHECKLIST)->map(fn ($label, $key) => ['key' => $key, 'label' => $label])->values(),
        ]);
    }

    public function show(Request $request, string $version): JsonResponse
    {
        return response()->json(['data' => $this->present($request, $this->reviews->version($version))]);
    }

    /** A 5-minute link to one of this version's files, for reviewers. */
    public function fileLink(Request $request, string $version, string $document): JsonResponse
    {
        $model = $this->reviews->version($version);
        $doc = Document::find($document);
        abort_if($doc === null || ! $this->files->mayRead($request->user(), $doc, app(CourseAuthors::class)), 404);
        abort_unless($this->files->usedBy($model, $doc->id), 404);

        return response()->json(['data' => $this->files->link($request->user(), $doc, true)]);
    }

    public function claim(Request $request, string $version): JsonResponse
    {
        return $this->after($request, $this->reviews->claim($request->user(), $version));
    }

    public function release(Request $request, string $version): JsonResponse
    {
        return $this->after($request, $this->reviews->release($request->user(), $version));
    }

    public function takeOver(Request $request, string $version): JsonResponse
    {
        return $this->after($request, $this->reviews->takeOver($request->user(), $version));
    }

    public function approve(Request $request, string $version): JsonResponse
    {
        $this->reviews->version($version);
        $this->clean($request);
        $data = $request->validate([
            'checklist' => ['required', 'array'],
            'checklist.*' => ['boolean'],
            'message' => ['nullable', 'string', 'max:2000'],
        ]);

        return $this->after($request, $this->reviews->approve($request->user(), $version, $data['checklist'], $data['message'] ?? null));
    }

    public function requestChanges(Request $request, string $version): JsonResponse
    {
        $this->reviews->version($version);

        return $this->after($request, $this->reviews->requestChanges($request->user(), $version, $this->message($request)));
    }

    public function reject(Request $request, string $version): JsonResponse
    {
        $this->reviews->version($version);

        return $this->after($request, $this->reviews->reject($request->user(), $version, $this->message($request)));
    }

    private function message(Request $request): string
    {
        $this->clean($request);

        return $request->validate(['message' => ['required', 'string', 'min:20', 'max:2000']], [
            'message.required' => 'Tell the provider what to change, in at least 20 characters.',
            'message.min' => 'Tell the provider what to change, in at least 20 characters.',
        ])['message'];
    }

    private function clean(Request $request): void
    {
        if (is_string($request->input('message'))) {
            $request->merge(['message' => SaveTalentProfileRequest::plainText($request->input('message'))]);
        }
    }

    private function after(Request $request, Version $version): JsonResponse
    {
        return response()->json(['data' => $this->present($request, $this->reviews->version($version->id))]);
    }

    /** @return array<string, mixed> */
    private function present(Request $request, Version $version): array
    {
        $user = $request->user();
        $course = $version->course;
        $open = $this->reviews->openReview($version);
        $rights = $version->rights_confirmed_by === null ? null : User::find($version->rights_confirmed_by);

        return [
            'id' => $version->id, 'course_id' => $course->id, 'slug' => $course->slug,
            'provider' => [...CoursePresenter::provider($course), 'about' => $course->provider->about],
            ...CoursePresenter::content($version, true), // reviewers check the right answers (K14)
            'rights_confirmed_by' => $rights?->full_name,
            'reviewer' => $open?->reviewer?->full_name, 'mine' => $open !== null && $open->reviewer_id === $user->id,
            'conflict' => $this->reviews->conflict($user, $course),
            'paused' => $course->provider->status !== 'approved',
            'changes' => app(VersionDiff::class)->between($version),
            'history' => CoursePresenter::history($course, true),
            'checklist' => collect(Review::CHECKLIST)->map(fn ($label, $key) => ['key' => $key, 'label' => $label])->values(),
        ];
    }
}
