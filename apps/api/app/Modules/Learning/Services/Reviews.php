<?php

namespace App\Modules\Learning\Services;

use App\Models\User;
use App\Modules\Audit\AuditLogger;
use App\Modules\Learning\Models\LearningCourse as Course;
use App\Modules\Learning\Models\LearningCourseVersion as Version;
use App\Modules\Learning\Models\LearningProvider as Provider;
use App\Modules\Learning\Models\LearningReview as Review;
use App\Modules\Opportunities\Models\OrganisationMember;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The reviewer's side (M8.4 §4.2; V1, V6 to V9, V12, V13). Holders of `learning.review` only. Each move locks the
 * version, checks the state, the conflict rule (also enforced by a trigger) and that the provider is approved.
 */
class Reviews
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly CourseNotices $notices,
    ) {}

    /** V6: why this person may not review this course, or null. */
    public function conflict(User $user, Course $course): ?string
    {
        $provider = $course->provider;
        if ($provider->user_id === $user->id) {
            return 'This is your own course.';
        }
        if ($provider->organisation_id !== null && OrganisationMember::where('organisation_id', $provider->organisation_id)->where('user_id', $user->id)->exists()) {
            return 'You belong to the organisation that wrote this course.';
        }
        if (DB::table('learning_version_authors')->whereIn('version_id', Version::where('course_id', $course->id)->select('id'))->where('user_id', $user->id)->exists()) {
            return 'You helped write this course.';
        }

        return null;
    }

    /**
     * The queue: everything with YTP, and decisions of the last 30 days.
     *
     * @return Collection<int, Version>
     */
    public function queue(): Collection
    {
        return Version::with(['course.provider'])
            ->where(fn ($q) => $q->whereIn('status', Version::WITH_YTP)
                ->orWhereIn('id', Review::whereIn('decision', [Review::APPROVED, Review::CHANGES_REQUESTED, Review::REJECTED])->where('decided_at', '>=', now()->subDays(30))->select('version_id')))
            ->orderByRaw("CASE WHEN status IN ('submitted', 'in_review') THEN 0 ELSE 1 END")
            ->orderBy('submitted_at')->get();
    }

    /** A version staff may open: submitted at least once. */
    public function version(string $versionId): Version
    {
        $version = Version::with('course.provider.organisation')->find($versionId);
        abort_if($version === null || $version->submitted_at === null, 404);

        return $version;
    }

    public function openReview(Version $version): ?Review
    {
        return Review::with('reviewer')->where('version_id', $version->id)->whereNull('decided_at')->first();
    }

    /** V7: take a waiting submission. */
    public function claim(User $user, string $versionId): Version
    {
        return $this->step($user, $versionId, function (Version $version) use ($user) {
            abort_unless($version->status === Version::SUBMITTED, 409, $version->status === Version::IN_REVIEW ? 'Another reviewer has taken this course.' : 'This course isn\'t waiting for review.');
            Review::create(['version_id' => $version->id, 'reviewer_id' => $user->id, 'claimed_at' => now()]);
            VersionLog::move($version, Version::IN_REVIEW, 'claimed', $user);

            return 'claimed';
        });
    }

    /** V7: give it back to the queue. */
    public function release(User $user, string $versionId): Version
    {
        return $this->step($user, $versionId, function (Version $version) use ($user) {
            $this->mine($user, $version)->forceFill(['decision' => 'released', 'decided_at' => now()])->save();
            VersionLog::move($version, Version::SUBMITTED, 'released', $user);

            return 'released';
        });
    }

    /** V7: take over another reviewer's turn (recorded), for when someone is away. */
    public function takeOver(User $user, string $versionId): Version
    {
        return $this->step($user, $versionId, function (Version $version) use ($user) {
            abort_unless($version->status === Version::IN_REVIEW, 409, 'Nobody has this course at the moment. Take it from the queue.');
            $open = $this->openReview($version);
            abort_if($open !== null && $open->reviewer_id === $user->id, 409, 'You already have this course.');
            $open?->forceFill(['decision' => 'taken_over', 'decided_at' => now()])->save();
            Review::create(['version_id' => $version->id, 'reviewer_id' => $user->id, 'claimed_at' => now()]);
            VersionLog::event($version, 'taken_over', Version::IN_REVIEW, Version::IN_REVIEW, $user);

            return 'taken_over';
        });
    }

    /**
     * V1, V9: approve and publish. The previous published or unpublished version is superseded.
     *
     * @param  array<string, bool>  $checklist
     */
    public function approve(User $user, string $versionId, array $checklist, ?string $message): Version
    {
        $missing = array_diff(array_keys(Review::CHECKLIST), array_keys(array_filter($checklist)));
        if ($missing !== []) {
            throw ValidationException::withMessages(['checklist' => 'Confirm every point of the checklist before approving.']);
        }

        return $this->step($user, $versionId, function (Version $version) use ($user, $message) {
            $review = $this->mine($user, $version);
            $review->forceFill(['decision' => Review::APPROVED, 'message' => $message, 'checklist' => array_fill_keys(array_keys(Review::CHECKLIST), true), 'decided_at' => now()])->save();
            foreach (Version::where('course_id', $version->course_id)->whereIn('status', [Version::PUBLISHED, Version::UNPUBLISHED])->lockForUpdate()->get() as $old) {
                VersionLog::move($old, Version::SUPERSEDED, 'superseded', $user);
            }
            VersionLog::move($version, Version::APPROVED, 'approved', $user, null, ['decided_at' => now()], $review->id);
            VersionLog::move($version, Version::PUBLISHED, 'published', $user, null, ['published_at' => now()]);
            $this->notices->decision($version, Review::APPROVED, $message);
            app(LearnerNotices::class)->newVersion($version); // M8.10 (N4): learners on older versions

            return 'approved';
        });
    }

    /** V4, V8: the same version opens for editing again. */
    public function requestChanges(User $user, string $versionId, string $message): Version
    {
        return $this->decide($user, $versionId, Review::CHANGES_REQUESTED, Version::CHANGES_REQUESTED, $message);
    }

    /** V5, V8: the version is closed; authors may start a new one from it. */
    public function reject(User $user, string $versionId, string $message): Version
    {
        return $this->decide($user, $versionId, Review::REJECTED, Version::REJECTED, $message);
    }

    private function decide(User $user, string $versionId, string $decision, string $to, string $message): Version
    {
        return $this->step($user, $versionId, function (Version $version) use ($user, $decision, $to, $message) {
            $review = $this->mine($user, $version);
            $review->forceFill(['decision' => $decision, 'message' => $message, 'decided_at' => now()])->save();
            VersionLog::move($version, $to, $decision, $user, null, ['decided_at' => now()], $review->id);
            $this->notices->decision($version, $decision, $message);

            return $decision;
        });
    }

    /** The caller's own open review of this version; 409 otherwise. */
    private function mine(User $user, Version $version): Review
    {
        abort_unless($version->status === Version::IN_REVIEW, 409, 'This course isn\'t in review.');
        $review = $this->openReview($version);
        abort_unless($review !== null && $review->reviewer_id === $user->id, 409, 'Another reviewer has this course. Take it over first.');

        return $review;
    }

    /** @param callable(Version): string $move */
    private function step(User $user, string $versionId, callable $move): Version
    {
        abort_unless($user->hasPermission('learning.review'), 403);
        $version = $this->version($versionId);
        if (($reason = $this->conflict($user, $version->course)) !== null) {
            abort(403, $reason.' Another reviewer must review it.');
        }

        return DB::transaction(function () use ($user, $version, $move) {
            $version = Version::whereKey($version->id)->lockForUpdate()->firstOrFail();
            $provider = Provider::whereKey($version->course->provider_id)->first();
            abort_unless($provider?->status === Provider::APPROVED, 409, 'The provider isn\'t approved at the moment, so this course is paused.');
            $event = $move($version);
            $this->audit->record("learning.course.{$event}", $user, $version->course, metadata: ['course_id' => $version->course_id, 'version_id' => $version->id]);

            return $version->fresh();
        });
    }
}
