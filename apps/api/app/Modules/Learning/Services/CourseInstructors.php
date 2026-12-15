<?php

namespace App\Modules\Learning\Services;

use App\Models\User;
use App\Modules\Audit\AuditLogger;
use App\Modules\Learning\Models\LearningCourse as Course;
use App\Modules\Learning\Models\LearningCourseInstructor as Instructor;
use App\Modules\Mentorship\Models\OrganisationMemberPermission as Key;
use App\Modules\Opportunities\Models\OrganisationMember;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Instructors of an organisation's course (M8.3, C10): a Learning manager assigns members who hold the
 * Instructor key; each instructor decides whether their name shows on the course page (off by default).
 * Removing the key or leaving the organisation removes the assignment.
 */
class CourseInstructors
{
    public function __construct(private readonly CourseAuthors $authors, private readonly AuditLogger $audit) {}

    /**
     * The organisation's members holding Instructor, and whether each is assigned to the course.
     *
     * @return list<array{member_id: string, name: string, assigned: bool, show_name: bool, is_me: bool}>
     */
    public function candidates(User $user, Course $course): array
    {
        if ($course->provider->organisation_id === null) {
            return [];
        }
        $assigned = Instructor::where('course_id', $course->id)->get()->keyBy('organisation_member_id');

        return OrganisationMember::with('user')->where('organisation_id', $course->provider->organisation_id)
            ->whereIn('id', Key::where('permission', LearningKeys::INSTRUCTOR)->select('organisation_member_id'))
            ->get()->sortBy(fn (OrganisationMember $m) => $m->user?->full_name)->values()
            ->map(fn (OrganisationMember $m) => [
                'member_id' => $m->id, 'name' => (string) $m->user?->full_name, 'assigned' => $assigned->has($m->id),
                'show_name' => (bool) $assigned->get($m->id)?->show_name, 'is_me' => $m->user_id === $user->id,
            ])->all();
    }

    /**
     * Replace the course's instructors (Learning manager only, so `writable`).
     *
     * @param  list<string>  $memberIds
     */
    public function set(User $user, string $courseId, array $memberIds): void
    {
        $course = $this->authors->writable($user, $courseId);
        abort_if($course->provider->organisation_id === null, 404);
        DB::transaction(function () use ($user, $course, $memberIds) {
            $valid = OrganisationMember::where('organisation_id', $course->provider->organisation_id)->whereIn('id', $memberIds)
                ->whereIn('id', Key::where('permission', LearningKeys::INSTRUCTOR)->select('organisation_member_id'))->pluck('id')->all();
            if (count($valid) !== count(array_unique($memberIds))) {
                throw ValidationException::withMessages(['member_ids' => 'Only members with the Instructor permission can be assigned.']);
            }
            $current = Instructor::where('course_id', $course->id)->pluck('organisation_member_id')->all();
            $added = array_values(array_diff($valid, $current));
            $removed = array_values(array_diff($current, $valid));
            Instructor::where('course_id', $course->id)->whereIn('organisation_member_id', $removed)->delete();
            foreach ($added as $memberId) {
                Instructor::create(['course_id' => $course->id, 'organisation_member_id' => $memberId, 'show_name' => false, 'assigned_by' => $user->id]);
            }
            if ($added !== [] || $removed !== []) {
                $this->audit->record('learning.instructors.changed', $user, $course, metadata: ['course_id' => $course->id, 'added' => $added, 'removed' => $removed]);
            }
        });
    }

    /** The instructor's own choice to show their name (C10). */
    public function showName(User $user, string $courseId, bool $show): void
    {
        $course = $this->authors->readable($user, $courseId);
        $member = $course->provider->organisation_id === null ? null : $this->authors->member($user, $course->provider->organisation_id);
        $row = $member === null ? null : Instructor::where('course_id', $course->id)->where('organisation_member_id', $member->id)->first();
        abort_if($row === null, 404);
        $row->update(['show_name' => $show]);
        $this->audit->record('learning.instructor.show_name', $user, $course, metadata: ['course_id' => $course->id, 'show_name' => $show]);
    }

    /** Called when a member loses the Instructor key: their assignments end (C10). */
    public static function removeForMember(string $memberId, ?User $actor): void
    {
        $courses = Instructor::where('organisation_member_id', $memberId)->pluck('course_id');
        if ($courses->isEmpty()) {
            return;
        }
        Instructor::where('organisation_member_id', $memberId)->delete();
        app(AuditLogger::class)->record('learning.instructors.changed', $actor, null, metadata: [
            'member_id' => $memberId, 'removed_from' => $courses->all(), 'cause' => 'instructor_key_removed',
        ]);
    }
}
