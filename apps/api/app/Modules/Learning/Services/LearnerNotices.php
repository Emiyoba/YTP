<?php

namespace App\Modules\Learning\Services;

use App\Models\User;
use App\Modules\Learning\Models\LearningCertificate as Certificate;
use App\Modules\Learning\Models\LearningCourse as Course;
use App\Modules\Learning\Models\LearningCourseVersion as Version;
use App\Modules\Learning\Models\LearningEnrolment as Enrolment;
use App\Modules\Learning\Models\LearningProvider as Provider;
use App\Modules\Learning\Models\LearningQuizAttempt as Attempt;
use App\Modules\Opportunities\Notifications\OpportunityNotice;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Learning notices to learners (M8.10, X23, N4, N5, D-262). Each goes to the person's learning notification list;
 * the ones worth an email are emailed unless the person turned that group off (N2), and some always are (N3).
 * Small actions the person just did (enrolling, a quiz result shown on screen) are kept in the list only. Sent
 * after the change that caused them is committed. Emails name only what the learner already sees.
 */
class LearnerNotices
{
    public const MY_LEARNING = '/app/learning/my';

    public const LIST_ONLY = ['database'];

    /** N5: told once, this many days before access ends. */
    public const REMIND_DAYS = 7;

    public function enrolled(Enrolment $enrolment): void
    {
        $this->send($enrolment->user, 'learning_enrolled', 'You are enrolled in a course',
            ['You enrolled in "'.$this->title($enrolment).'". Your progress is saved as you go.'], $this->path($enrolment), self::LIST_ONLY);
    }

    public function quizResult(Attempt $attempt, Enrolment $enrolment): void
    {
        $line = $attempt->passed
            ? "You passed the quiz \"{$attempt->item->title}\" in \"{$this->title($enrolment)}\" with {$attempt->score}%."
            : "You scored {$attempt->score}% in the quiz \"{$attempt->item->title}\" in \"{$this->title($enrolment)}\". The pass mark is {$attempt->item->pass_mark}%.";
        $this->send($enrolment->user, 'learning_quiz_result', $attempt->passed ? 'You passed a quiz' : 'Your quiz result', [$line], $this->path($enrolment), self::LIST_ONLY);
    }

    public function completed(Enrolment $enrolment): void
    {
        $this->send($enrolment->user, 'learning_completed', 'You completed a course', [
            'Well done: you completed "'.$this->title($enrolment).'".',
            'If the course offers a certificate or a record of completion, you can get it from the course in My learning.',
        ], $this->path($enrolment));
    }

    public function certificateIssued(Certificate $certificate): void
    {
        $what = $certificate->kind === Certificate::CERTIFICATE ? 'certificate of completion' : 'record of completion';
        $this->send($certificate->user, 'learning_certificate_issued', "Your {$what} is ready", [
            "Your {$what} for \"{$certificate->course_title}\" is ready. Its reference is ".Certificate::display($certificate->reference).'.',
            'Anyone you share the reference with can check it on YTP.',
        ], self::MY_LEARNING);
    }

    public function certificateRevoked(Certificate $certificate): void
    {
        $this->send($certificate->user, 'learning_certificate_revoked', 'YTP revoked one of your certificates', [
            'YTP revoked your '.$this->kind($certificate).' for "'.$certificate->course_title.'" ('.Certificate::display($certificate->reference).'). It no longer checks as valid.',
            'Reason: '.$certificate->revocation_reason,
            'If you think this is wrong, you can ask once for a review from the course in My learning. A different administrator will decide.',
        ], self::MY_LEARNING);
    }

    public function certificateReissued(Certificate $new, string $reason): void
    {
        $this->send($new->user, 'learning_certificate_reissued', 'YTP reissued one of your certificates', [
            'YTP reissued your '.$this->kind($new).' for "'.$new->course_title.'". Its new reference is '.Certificate::display($new->reference).'; the old one now shows as replaced.',
            'Reason: '.$reason,
        ], self::MY_LEARNING);
    }

    public function certificateAppealDecided(Certificate $certificate): void
    {
        $line = $certificate->appeal_outcome === 'restored'
            ? 'A different administrator reviewed it and restored your '.$this->kind($certificate).'. It checks as valid again.'
            : 'A different administrator reviewed it and kept the revocation.';
        $this->send($certificate->user, 'learning_certificate_appeal_decided', 'Your request for review has been decided', [
            'You asked YTP to review the revocation of your '.$this->kind($certificate).' for "'.$certificate->course_title.'".',
            $line, 'Reason: '.$certificate->appeal_reason,
        ], self::MY_LEARNING);
    }

    /** A3, N4: learners on an older version are told a newer one is published; they stay on theirs. */
    public function newVersion(Version $published): void
    {
        $this->learners($published->course_id, fn ($q) => $q->where('learning_enrolments.status', Enrolment::ACTIVE)
            ->whereIn('version_id', Version::where('course_id', $published->course_id)->where('version_no', '<', $published->version_no)->select('id')))
            ->each(fn (Enrolment $e) => $this->send($e->user, 'learning_new_version', 'A course you take has a new version', [
                "\"{$published->title}\" has a new version ({$published->version_no}). You stay on the version you enrolled in, with your progress.",
            ], $this->path($e)));
    }

    /** N4: a course paused by YTP (the course or its provider suspended); learners keep their progress. */
    public function paused(Course $course): void
    {
        $this->active($course)->each(fn (Enrolment $e) => $this->send($e->user, 'learning_course_paused', 'A course you take is paused', [
            '"'.$this->title($e).'" is paused while YTP checks it. Your progress is kept, and you will be told when it is back.',
        ], $this->path($e)));
    }

    public function resumed(Course $course): void
    {
        $this->active($course)->each(fn (Enrolment $e) => $this->send($e->user, 'learning_course_resumed', 'A course you take is back', [
            '"'.$this->title($e).'" is open again. You can carry on where you left off.',
        ], $this->path($e)));
    }

    /** N4, A10: the provider left; learners keep access until the date given. */
    public function closing(Provider $provider): void
    {
        Enrolment::with(['user', 'version'])->whereIn('course_id', Course::where('provider_id', $provider->id)->select('id'))
            ->where('status', Enrolment::ACTIVE)->whereNotNull('access_ends_at')->get()
            ->each(fn (Enrolment $e) => $this->send($e->user, 'learning_course_closing', 'A course you take is closing', [
                '"'.$e->version->title.'" is closing because its provider has left YTP. You can use it until '.$e->access_ends_at->format('j F Y').'; your record is kept after that.',
            ], $this->path($e)));
    }

    /** N5: the daily round, once per enrolment and end date. @return int how many were told */
    public function remindAccessEnding(): int
    {
        $count = 0;
        Enrolment::with(['user', 'version'])->where('status', Enrolment::ACTIVE)
            ->whereNotNull('access_ends_at')->where('access_ends_at', '>', now())->where('access_ends_at', '<=', now()->addDays(self::REMIND_DAYS))
            ->get()->each(function (Enrolment $e) use (&$count) {
                if ($e->user === null) {
                    return;
                }
                $key = 'learning_access_ending:'.$e->id.':'.$e->access_ends_at->toDateString();
                if (DB::table('notifications')->where('notifiable_type', User::class)->where('notifiable_id', $e->user_id)->where('data->key', $key)->exists()) {
                    return;
                }
                $this->send($e->user, 'learning_access_ending', 'Your access to a course ends soon', [
                    'Your access to "'.$e->version->title.'" ends on '.$e->access_ends_at->format('j F Y').'. Finish what you need before then; your record is kept.',
                ], $this->path($e), key: $key);
                $count++;
            });

        return $count;
    }

    /* Helpers ----------------------------------------------------------------------------------------------- */

    /** @return Collection<int, Enrolment> active learners who can open the course now (not ended). */
    private function active(Course $course): Collection
    {
        return $this->learners($course->id, fn ($q) => $q->where('learning_enrolments.status', Enrolment::ACTIVE)
            ->where(fn ($a) => $a->whereNull('access_ends_at')->orWhere('access_ends_at', '>', now())));
    }

    /** @return Collection<int, Enrolment> */
    private function learners(string $courseId, callable $filter): Collection
    {
        $query = Enrolment::with(['user', 'version'])->where('course_id', $courseId);
        $filter($query);

        return $query->get()->filter(fn (Enrolment $e) => $e->user !== null)->values();
    }

    private function title(Enrolment $enrolment): string
    {
        return (string) $enrolment->version->title;
    }

    private function path(Enrolment $enrolment): string
    {
        return self::MY_LEARNING.'/'.$enrolment->id;
    }

    private function kind(Certificate $certificate): string
    {
        return $certificate->kind === Certificate::CERTIFICATE ? 'certificate of completion' : 'record of completion';
    }

    /**
     * @param  list<string>  $lines
     * @param  list<string>  $channels
     */
    private function send(?User $user, string $kind, string $subject, array $lines, string $path, array $channels = ['mail', 'database'], ?string $key = null): void
    {
        if ($user === null) {
            return;
        }
        Notification::send($user, new OpportunityNotice($kind, 'learning', $subject, $lines, $path, key: $key, channels: $channels));
    }
}
