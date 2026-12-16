<?php

namespace App\Modules\Learning\Services;

use App\Models\User;
use App\Modules\Learning\Models\LearningEnrolment as Enrolment;

/**
 * M8.6 (A11, R14, X22): the learners of a course, for its authors and assigned instructors. First names, progress,
 * last activity and status only: never surnames, emails, profiles or other courses.
 */
class CourseLearners
{
    public function __construct(private readonly CourseAuthors $authors, private readonly Enrolments $enrolments) {}

    /** @return list<array<string, mixed>> */
    public function list(User $user, string $courseId): array
    {
        $course = $this->authors->readable($user, $courseId);

        return Enrolment::with(['user:id,first_name', 'version:id,version_no'])->where('course_id', $course->id)
            ->orderByRaw("CASE status WHEN 'active' THEN 0 WHEN 'completed' THEN 1 ELSE 2 END")->orderByDesc('last_activity_at')->get()
            ->map(fn (Enrolment $e) => [
                'id' => $e->id, 'first_name' => $e->user->first_name, 'version_no' => $e->version->version_no, 'status' => $e->status,
                'percent' => $this->enrolments->progress($e)['percent'],
                'last_activity_at' => $e->last_activity_at?->toIso8601ZuluString(), 'completed_at' => $e->completed_at?->toIso8601ZuluString(),
            ])->values()->all();
    }
}
