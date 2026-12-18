<?php

namespace App\Modules\Learning\Services;

use App\Models\User;
use App\Modules\Learning\Models\LearningAppeal as Appeal;
use App\Modules\Learning\Models\LearningCertificate as Certificate;
use App\Modules\Learning\Models\LearningCohort as Cohort;
use App\Modules\Learning\Models\LearningCourse as Course;
use App\Modules\Learning\Models\LearningCourseVersion as Version;
use App\Modules\Learning\Models\LearningEnrolment as Enrolment;
use App\Modules\Learning\Models\LearningProvider as Provider;
use App\Modules\Learning\Models\LearningReport as Report;

/**
 * The staff learning dashboard (M8.10, N13, D-262), for `learning.monitor`. Counts and states only, never a learner.
 * YTP's own work queues (courses, reviews, providers, cohorts, reports, appeals) are exact; counts of learners'
 * enrolments, completions and certificates are suppressed below 5 (Z3), and a total is hidden when it would give
 * one away. Each queue says whether this person may open it.
 */
class LearningDashboard
{
    /** @return array<string, mixed> */
    public function for(User $staff): array
    {
        $since = now()->subDays(30);
        $versions = Version::query()->selectRaw('status, count(*) AS n')->groupBy('status')->pluck('n', 'status')->map(fn ($n) => (int) $n);
        $waiting = Version::whereIn('status', [Version::SUBMITTED, Version::IN_REVIEW]);
        $oldest = (clone $waiting)->min('submitted_at');
        $enrolments = Enrolment::query()->selectRaw('status, count(*) AS n')->groupBy('status')->pluck('n', 'status')->map(fn ($n) => (int) $n);
        $byStatus = fn (string $s) => (int) ($enrolments[$s] ?? 0);
        $parts = [$byStatus(Enrolment::ACTIVE), $byStatus(Enrolment::COMPLETED), $byStatus(Enrolment::WITHDRAWN), $byStatus(Enrolment::EXPIRED)];

        return [
            'courses' => [
                'versions' => collect(['draft', 'submitted', 'in_review', 'changes_requested', 'rejected', 'published', 'unpublished', 'superseded'])
                    ->mapWithKeys(fn (string $s) => [$s => (int) ($versions[$s] ?? 0)])->all(),
                'listed' => Course::where('status', Course::ACTIVE)->whereHas('versions', fn ($q) => $q->where('status', Version::PUBLISHED))->count(),
                'suspended' => Course::where('status', Course::SUSPENDED)->count(),
            ],
            'reviews' => [
                'waiting' => (clone $waiting)->count(),
                'oldest_wait_days' => $oldest === null ? null : (int) floor(now()->diffInDays($oldest, true)),
                'can_open' => $staff->hasPermission('learning.review'),
            ],
            'providers' => [
                ...collect(Provider::STATUSES)->mapWithKeys(fn (string $s) => [$s => Provider::where('status', $s)->count()])->all(),
                'can_open' => $staff->hasPermission('learning.providers.manage'),
            ],
            'cohorts' => collect(['draft', 'open', 'closed', 'archived'])->mapWithKeys(fn (string $s) => [$s => Cohort::where('status', $s)->count()])->all(),
            'safety' => [
                'open_reports' => Report::where('status', Report::OPEN)->count(),
                'pending_appeals' => Appeal::where('status', Appeal::PENDING)->count(),
                'can_open' => $staff->hasPermission('learning.moderate'),
            ],
            'certificate_appeals' => [
                'pending' => Certificate::where('status', Certificate::REVOKED)->whereNotNull('appeal_text')->whereNull('appeal_outcome')->count(),
                'can_open' => $staff->hasPermission('learning.certificates.manage'),
            ],
            // Learners: suppressed below 5 (Z3). No per-course or per-person numbers.
            'learners' => [
                'enrolments' => [
                    'active' => SmallCounts::show($parts[0]), 'completed' => SmallCounts::show($parts[1]),
                    'withdrawn' => SmallCounts::show($parts[2]), 'ended' => SmallCounts::show($parts[3]),
                    'total' => SmallCounts::total($parts),
                ],
                'last_30_days' => SmallCounts::row([
                    'enrolled' => Enrolment::where('enrolled_at', '>=', $since)->count(),
                    'completed' => Enrolment::where('completed_at', '>=', $since)->count(),
                    'certificates_issued' => Certificate::where('issued_at', '>=', $since)->count(),
                ]),
                'certificates' => SmallCounts::row([
                    'valid' => Certificate::where('status', Certificate::VALID)->count(),
                    'revoked' => Certificate::where('status', Certificate::REVOKED)->count(),
                ]),
                'suppression' => 'Counts from 1 to 4 show as "'.SmallCounts::FEWER.'".',
            ],
        ];
    }
}
