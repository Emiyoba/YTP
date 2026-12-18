<?php

namespace App\Modules\Learning\Services;

use App\Models\User;
use App\Modules\Learning\Models\LearningCourse as Course;
use App\Modules\Learning\Models\LearningCourseInstructor as Instructor;
use App\Modules\Learning\Models\LearningProvider as Provider;
use App\Modules\Opportunities\Models\OrganisationMember;
use Illuminate\Support\Collection;

/**
 * Who may write or read a course (M8.3 §4.2; M8_1_DESIGN §5; C1, C2, C10). Everyone else gets 404.
 *  - write: the trainer of an approved trainer provider; members of an approved organisation provider holding
 *    Learning manager (C1);
 *  - read: the same people while the provider is not approved (C2), the organisation's owners, and instructors
 *    assigned to the course.
 */
class CourseAuthors
{
    public const WRITE = 'write';

    public const READ = 'read';

    public function __construct(private readonly LearningKeys $keys) {}

    /** The caller's access to a provider's courses in general: write, read or null. */
    public function providerAccess(User $user, Provider $provider): ?string
    {
        if ($provider->user_id !== null) {
            if ($provider->user_id !== $user->id) {
                return null;
            }

            return $provider->status === Provider::APPROVED && $user->hasPermission('learning.provide') ? self::WRITE : self::READ;
        }
        $member = $this->member($user, (string) $provider->organisation_id);
        if ($member === null) {
            return null;
        }
        if ($this->keys->has($member, LearningKeys::MANAGER)) {
            return $provider->status === Provider::APPROVED && $member->organisation?->suspended_at === null ? self::WRITE : self::READ;
        }

        return $member->isOwner() ? self::READ : null;
    }

    /** The caller's access to one course: write, read or null. */
    public function courseAccess(User $user, Course $course): ?string
    {
        $provider = $course->provider;
        $access = $this->providerAccess($user, $provider);
        if ($access === self::WRITE && $course->status !== Course::ACTIVE) {
            return self::READ;
        }
        if ($access !== null) {
            return $access;
        }
        if ($provider->organisation_id !== null && ($member = $this->member($user, $provider->organisation_id)) !== null
            && $this->keys->has($member, LearningKeys::INSTRUCTOR)
            && Instructor::where('course_id', $course->id)->where('organisation_member_id', $member->id)->exists()) {
            return self::READ;
        }

        return null;
    }

    /** The course, or 404 when the caller may not see it. */
    public function readable(User $user, string $courseId): Course
    {
        $course = Course::with('provider.organisation')->find($courseId);
        abort_if($course === null || $this->courseAccess($user, $course) === null, 404);

        return $course;
    }

    /** The course, 404 when hidden and 403 with the reason when the caller may only read it. */
    public function writable(User $user, string $courseId): Course
    {
        $course = $this->readable($user, $courseId);
        abort_unless($this->courseAccess($user, $course) === self::WRITE, 403, $this->readOnlyReason($user, $course) ?? 'You can read this course but not change it.');

        return $course;
    }

    /** Why the caller can't change the course, in words for the editor; null when they can. */
    public function readOnlyReason(User $user, Course $course): ?string
    {
        $access = $this->courseAccess($user, $course);
        if ($access === self::WRITE || $access === null) {
            return null;
        }
        $provider = $course->provider;
        if ($provider->organisation_id !== null) {
            $member = $this->member($user, $provider->organisation_id);
            if ($member !== null && ! $this->keys->has($member, LearningKeys::MANAGER)) {
                return $member->isOwner()
                    ? 'Owners read the organisation\'s courses. To write them, give yourself the Learning manager permission.'
                    : 'You can read this course because you are one of its instructors.';
            }
            if ($provider->organisation?->suspended_at !== null) {
                return 'The organisation is suspended, so its courses can\'t be changed.';
            }
        }
        // M8.10 (N9): a course YTP suspended can't be changed or sent for review until it is reinstated.
        if ($course->status === Course::SUSPENDED && $provider->status === Provider::APPROVED) {
            return 'YTP suspended this course while it is checked, so it can\'t be changed for now.';
        }

        return match ($provider->status) {
            Provider::SUSPENDED => 'YTP suspended this provider, so its courses can\'t be changed for now.',
            Provider::WITHDRAWN => 'This provider record is withdrawn, so its courses can\'t be changed. Open it again to keep writing.',
            default => 'This provider isn\'t approved, so its courses can\'t be changed.',
        };
    }

    /**
     * Providers the caller can see courses of, with their access.
     *
     * @return Collection<int, array{provider: Provider, access: string}>
     */
    public function providersFor(User $user): Collection
    {
        $rows = collect();
        $trainer = Provider::where('user_id', $user->id)->first();
        if ($trainer !== null) {
            $rows->push(['provider' => $trainer, 'access' => (string) $this->providerAccess($user, $trainer)]);
        }
        $orgIds = OrganisationMember::where('user_id', $user->id)->pluck('organisation_id');
        foreach (Provider::with('organisation')->whereIn('organisation_id', $orgIds)->get() as $provider) {
            $access = $this->providerAccess($user, $provider);
            if ($access !== null) {
                $rows->push(['provider' => $provider, 'access' => $access]);
            }
        }

        return $rows;
    }

    /**
     * Course ids the caller reads only as an assigned instructor.
     *
     * @return Collection<int, string>
     */
    public function instructorCourseIds(User $user): Collection
    {
        $memberIds = OrganisationMember::where('user_id', $user->id)->get()
            ->filter(fn (OrganisationMember $m) => $this->keys->has($m, LearningKeys::INSTRUCTOR))->pluck('id');

        return Instructor::whereIn('organisation_member_id', $memberIds)->pluck('course_id');
    }

    public function member(User $user, string $organisationId): ?OrganisationMember
    {
        return OrganisationMember::with('organisation')->where('organisation_id', $organisationId)->where('user_id', $user->id)->first();
    }
}
