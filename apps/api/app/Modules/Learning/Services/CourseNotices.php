<?php

namespace App\Modules\Learning\Services;

use App\Modules\Learning\Models\LearningCourseVersion as Version;
use App\Modules\Learning\Models\LearningReview as Review;
use App\Modules\Opportunities\Notifications\OpportunityNotice;
use Illuminate\Support\Facades\Notification;

/**
 * V13: authors hear about every decision. Organisations through their owners and Learning managers (in-app and
 * email, as for provider decisions); trainers by email. The message is signed "YTP reviewer" (V8).
 */
class CourseNotices
{
    public function __construct(private readonly LearningKeys $keys) {}

    public function decision(Version $version, string $decision, ?string $message): void
    {
        $course = $version->course()->with('provider.user')->first();
        $provider = $course->provider;
        $title = $version->title;
        [$subject, $line] = match ($decision) {
            Review::APPROVED => ['Your course is published on YTP', "YTP approved \"{$title}\" (version {$version->version_no}). It is published, and learners will find it when the Learning Centre opens."],
            Review::CHANGES_REQUESTED => ['YTP asked for changes to your course', "YTP reviewed \"{$title}\" (version {$version->version_no}) and asked for changes. Make them, then send the course for review again."],
            default => ['Your course was not approved', "YTP reviewed \"{$title}\" (version {$version->version_no}) and did not approve it. You can start a new version from it."],
        };
        $lines = $message === null ? [$line] : [$line, 'Message from the YTP reviewer: '.$message];

        if ($provider->organisation_id !== null) {
            Notification::send($this->keys->contacts($provider->organisation_id), new OpportunityNotice(
                'learning_course_'.$decision, 'employer', $subject, $lines,
                "/app/employer/organisations/{$provider->organisation_id}/learning/courses/{$course->id}?tab=review",
            ));
        } elseif ($provider->user !== null) {
            // M8.10 (N1, N4): in the trainer's learning notification list as well as by email.
            Notification::send($provider->user, new OpportunityNotice('learning_course_'.$decision, 'learning', $subject, $lines, "/app/partner/courses/{$course->id}?tab=review"));
        }
    }
}
