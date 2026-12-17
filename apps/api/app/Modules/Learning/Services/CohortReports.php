<?php

namespace App\Modules\Learning\Services;

use App\Modules\Entitlements\Services\Sponsors;
use App\Modules\Learning\Models\LearningCertificate as Certificate;
use App\Modules\Learning\Models\LearningCohort as Cohort;
use App\Modules\Learning\Models\LearningEnrolment as Enrolment;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M8.9 reports, counts only (S12, S13, X22, X27). Organisations see their cohorts and courses; finance staff see an
 * agreement's sponsored cohorts. Never a name, an email or any learner-level row.
 */
class CohortReports
{
    public const COLUMNS = ['invited', 'joined', 'started', 'completed', 'certificates'];

    /** @return array{cohorts: list<array<string, mixed>>, courses: list<array<string, mixed>>, totals: array<string, int|string>} */
    public function organisation(string $organisationId): array
    {
        $cohorts = Cohort::with('courses')->where('organisation_id', $organisationId)->where('status', '<>', Cohort::DRAFT)->orderBy('created_at')->get();

        return $this->report($cohorts);
    }

    /** @return array{agreement: array<string, mixed>, cohorts: list<array<string, mixed>>, courses: list<array<string, mixed>>, totals: array<string, int|string>} */
    public function agreement(string $agreementId): array
    {
        $agreement = app(Sponsors::class)->brief($agreementId);
        abort_if($agreement === null, 404);
        $cohorts = Cohort::with(['courses', 'organisation'])->where('partner_agreement_id', $agreement['id'])->where('status', '<>', Cohort::DRAFT)->orderBy('created_at')->get();

        return ['agreement' => [
            'id' => $agreement['id'], 'reference' => $agreement['reference'], 'partner_name' => $agreement['partner_name'], 'status' => $agreement['status'],
        ]] + $this->report($cohorts, withOrganisation: true);
    }

    /**
     * @param  array{cohorts: list<array<string, mixed>>, courses: list<array<string, mixed>>, totals: array<string, int|string>}  $report
     */
    public function csv(array $report): string
    {
        $out = fopen('php://temp', 'r+');
        $head = ['Cohort', 'Organisation', 'Course', ...array_map('ucfirst', self::COLUMNS)];
        fputcsv($out, $head);
        foreach ($report['cohorts'] as $c) {
            fputcsv($out, [$c['name'], $c['organisation'] ?? '', 'All courses', ...array_map(fn ($k) => $c['counts'][$k], self::COLUMNS)]);
        }
        foreach ($report['courses'] as $c) {
            fputcsv($out, [$c['cohort'], $c['organisation'] ?? '', $c['title'], ...array_map(fn ($k) => $c['counts'][$k] ?? '', self::COLUMNS)]);
        }
        fputcsv($out, ['Total', '', '', ...array_map(fn ($k) => $report['totals'][$k], self::COLUMNS)]);
        rewind($out);
        $csv = stream_get_contents($out);
        fclose($out);

        return (string) $csv;
    }

    /**
     * @param  Collection<int, Cohort>  $cohorts
     * @return array{cohorts: list<array<string, mixed>>, courses: list<array<string, mixed>>, totals: array<string, int|string>}
     */
    private function report(Collection $cohorts, bool $withOrganisation = false): array
    {
        $rows = [];
        $courses = [];
        $raw = [];
        foreach ($cohorts as $cohort) {
            $counts = $this->counts($cohort, null);
            $raw[] = $counts;
            $rows[] = array_filter([
                'id' => $cohort->id, 'name' => $cohort->name, 'status' => $cohort->status, 'sponsored' => $cohort->sponsored(),
                'organisation' => $withOrganisation ? $cohort->organisation->name : null,
                'counts' => SmallCounts::row($counts),
            ], fn ($v) => $v !== null);
            foreach ($cohort->courses as $course) {
                $courses[] = array_filter([
                    'cohort' => $cohort->name, 'cohort_id' => $cohort->id, 'course_id' => $course->id,
                    'title' => $this->title($course->id), 'organisation' => $withOrganisation ? $cohort->organisation->name : null,
                    // Invitations are to the cohort, not a course.
                    'counts' => array_diff_key(SmallCounts::row($this->counts($cohort, $course->id)), ['invited' => true]),
                ], fn ($v) => $v !== null);
            }
        }
        $totals = [];
        foreach (self::COLUMNS as $key) {
            $totals[$key] = SmallCounts::total(array_column($raw, $key));
        }

        return ['cohorts' => $rows, 'courses' => $courses, 'totals' => $totals];
    }

    /** @return array<string, int> the raw counts for a cohort, or one of its courses */
    private function counts(Cohort $cohort, ?string $courseId): array
    {
        $enrolments = DB::table('learning_cohort_enrolments as ce')->join('learning_cohort_members as m', 'm.id', '=', 'ce.member_id')
            ->join('learning_enrolments as e', 'e.id', '=', 'ce.enrolment_id')->where('m.cohort_id', $cohort->id)
            ->when($courseId !== null, fn ($q) => $q->where('e.course_id', $courseId));
        $started = (clone $enrolments)->where(fn ($q) => $q->where('e.status', Enrolment::COMPLETED)
            ->orWhereExists(fn ($s) => $s->from('learning_item_completions')->whereColumn('learning_item_completions.enrolment_id', 'e.id')));

        return [
            'invited' => $courseId === null ? $cohort->invitations()->count() : 0,
            'joined' => $courseId === null ? $cohort->members()->count() : (clone $enrolments)->distinct()->count('m.user_id'),
            'started' => $started->distinct()->count('e.id'),
            'completed' => (clone $enrolments)->where('e.status', Enrolment::COMPLETED)->distinct()->count('e.id'),
            'certificates' => Certificate::where('status', Certificate::VALID)->whereIn('enrolment_id', (clone $enrolments)->select('e.id'))->count(),
        ];
    }

    private function title(string $courseId): string
    {
        return (string) DB::table('learning_course_versions')->where('course_id', $courseId)
            ->orderByRaw("CASE status WHEN 'published' THEN 0 ELSE 1 END")->orderByDesc('version_no')->value('title');
    }
}
