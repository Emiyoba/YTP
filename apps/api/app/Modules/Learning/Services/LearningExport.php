<?php

namespace App\Modules\Learning\Services;

use App\Models\User;
use App\Modules\Learning\Models\LearningCourse as Course;
use App\Modules\Learning\Models\LearningCourseVersion as Version;
use App\Modules\Learning\Models\LearningEnrolment as Enrolment;
use App\Modules\Learning\Models\LearningItemCompletion as Completion;
use App\Modules\Learning\Models\LearningProvider as Provider;
use App\Modules\Learning\Models\LearningReview as Review;

/**
 * The learning part of a person's data download (X25; M8.3 §4.2): their trainer provider record and the courses
 * they created, with the page fields of each version. Learner records join in M8.6 and later.
 */
class LearningExport
{
    /** @return array<string, mixed> */
    public function for(User $user): array
    {
        $provider = Provider::where('user_id', $user->id)->first();

        return [
            'provider' => $provider === null ? null : [
                'public_name' => $provider->public_name, 'about' => $provider->about, 'status' => $provider->status,
                'created_at' => $provider->created_at->toIso8601ZuluString(),
            ],
            'courses_created' => Course::where('created_by', $user->id)->orderBy('created_at')->get()->map(fn (Course $c) => [
                'slug' => $c->slug, 'status' => $c->status, 'created_at' => $c->created_at->toIso8601ZuluString(),
                'versions' => Version::where('course_id', $c->id)->orderBy('version_no')->get()->map(fn (Version $v) => [
                    'version' => $v->version_no, 'status' => $v->status, 'title' => $v->title, 'summary' => $v->summary,
                    'objectives' => $v->objectives, 'level' => $v->level, 'language' => $v->language,
                    'estimated_hours' => $v->estimated_hours === null ? null : (float) $v->estimated_hours,
                    'prerequisites' => $v->prerequisites, 'third_party_material' => $v->third_party_material,
                    'rights_confirmed_at' => $v->rights_confirmed_at?->toIso8601ZuluString(),
                    // M8.4: review dates and the reviewers' messages, signed "YTP reviewer" (V8).
                    'submitted_at' => $v->submitted_at?->toIso8601ZuluString(), 'published_at' => $v->published_at?->toIso8601ZuluString(),
                    'review_messages' => Review::where('version_id', $v->id)->whereNotNull('message')->orderBy('decided_at')->get()
                        ->map(fn (Review $r) => ['decision' => $r->decision, 'from' => 'YTP reviewer', 'message' => $r->message, 'at' => $r->decided_at?->toIso8601ZuluString()])->all(),
                ])->all(),
            ])->all(),
            // M8.4: decisions this person made as a Learning Reviewer.
            'reviews_made' => Review::with('version')->where('reviewer_id', $user->id)->whereNotNull('decided_at')->orderBy('decided_at')->get()
                ->map(fn (Review $r) => ['course_version_id' => $r->version_id, 'decision' => $r->decision, 'message' => $r->message, 'at' => $r->decided_at?->toIso8601ZuluString()])->all(),
            // M8.6 (A14): the courses this person took, with their own marks.
            'enrolments' => Enrolment::with('version')->withCount('completions')->where('user_id', $user->id)->orderBy('enrolled_at')->get()->map(fn (Enrolment $e) => [
                'course' => $e->version->title, 'version' => $e->version->version_no, 'status' => $e->status, 'source' => $e->source,
                'enrolled_at' => $e->enrolled_at->toIso8601ZuluString(), 'completed_at' => $e->completed_at?->toIso8601ZuluString(),
                'withdrawn_at' => $e->withdrawn_at?->toIso8601ZuluString(), 'access_ends_at' => $e->access_ends_at?->toIso8601ZuluString(),
                'items_marked_done' => Completion::with('item')->where('enrolment_id', $e->id)->orderBy('completed_at')->get()
                    ->map(fn (Completion $c) => ['item' => $c->item?->title, 'at' => $c->completed_at->toIso8601ZuluString()])->all(),
            ])->all(),
        ];
    }
}
