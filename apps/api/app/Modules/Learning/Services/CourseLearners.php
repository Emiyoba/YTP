<?php

namespace App\Modules\Learning\Services;

use App\Models\User;
use App\Modules\Learning\Models\LearningCertificate as Certificate;
use App\Modules\Learning\Models\LearningEnrolment as Enrolment;
use App\Modules\Learning\Models\LearningItem as Item;
use App\Modules\Learning\Models\LearningQuizAttempt as Attempt;
use Illuminate\Support\Facades\DB;

/**
 * M8.6 (A11, R14, X22): the learners of a course, for its authors and assigned instructors. First names, progress,
 * last activity and status only: never surnames, emails, profiles or other courses. M8.7 (K13): each quiz's result
 * (passed or not, best score, attempts used), never the learner's answers. M8.8 (L13): whether a certificate or record
 * was issued.
 */
class CourseLearners
{
    public function __construct(private readonly CourseAuthors $authors, private readonly Enrolments $enrolments, private readonly Quizzes $quizzes) {}

    /** @return list<array<string, mixed>> */
    public function list(User $user, string $courseId): array
    {
        $course = $this->authors->readable($user, $courseId);
        $enrolments = Enrolment::with(['user:id,first_name', 'version:id,version_no'])->where('course_id', $course->id)
            ->orderByRaw("CASE status WHEN 'active' THEN 0 WHEN 'completed' THEN 1 ELSE 2 END")->orderByDesc('last_activity_at')->get();
        $attempts = Attempt::whereIn('enrolment_id', $enrolments->pluck('id'))->get()->groupBy('enrolment_id');
        // M8.8 (L13): the kind of a valid certificate or record, never its reference, name or reasons.
        $issued = Certificate::whereIn('enrolment_id', $enrolments->pluck('id'))->where('status', Certificate::VALID)->pluck('kind', 'enrolment_id');
        // M8.9 (S13): the cohort, if any, of this provider through which the learner takes the course.
        $cohorts = DB::table('learning_cohort_enrolments as ce')->join('learning_cohort_members as m', 'm.id', '=', 'ce.member_id')
            ->join('learning_cohorts as c', 'c.id', '=', 'm.cohort_id')->where('c.provider_id', $course->provider_id)
            ->whereIn('ce.enrolment_id', $enrolments->pluck('id'))->orderBy('m.joined_at')->pluck('c.name', 'ce.enrolment_id');
        $quizzes = [];

        return $enrolments->map(function (Enrolment $e) use ($attempts, $issued, $cohorts, &$quizzes) {
            $quizzes[$e->version_id] ??= $this->enrolments->items($e->version_id)->where('kind', Item::QUIZ)->values();
            $mine = $attempts->get($e->id, collect())->groupBy('item_id');

            return [
                'id' => $e->id, 'first_name' => $e->user->first_name, 'version_no' => $e->version->version_no, 'status' => $e->status,
                'percent' => $this->enrolments->progress($e)['percent'],
                'last_activity_at' => $e->last_activity_at?->toIso8601ZuluString(), 'completed_at' => $e->completed_at?->toIso8601ZuluString(),
                'certificate' => $issued->get($e->id),
                'cohort' => $cohorts->get($e->id),
                'quizzes' => $quizzes[$e->version_id]->map(function (Item $i) use ($mine) {
                    $s = $this->quizzes->state($i, $mine->get($i->id, collect()));

                    return ['item_id' => $i->id, 'title' => $i->title, 'passed' => $s['passed'], 'best_score' => $s['best_score'], 'attempts_used' => $s['attempts_used']];
                })->all(),
            ];
        })->values()->all();
    }
}
