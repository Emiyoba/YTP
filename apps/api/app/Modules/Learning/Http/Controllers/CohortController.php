<?php

namespace App\Modules\Learning\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Entitlements\Services\Sponsors;
use App\Modules\Learning\Models\LearningCohort as Cohort;
use App\Modules\Learning\Models\LearningCohortInvitation;
use App\Modules\Learning\Services\CohortReports;
use App\Modules\Learning\Services\Cohorts;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/**
 * M8.9 (D-258): an organisation's cohorts, for its `learning.manager` holders (S1), and its counts-only reports for
 * managers and `learning.reporting` holders (S13). Anyone outside the organisation gets 404.
 */
class CohortController extends Controller
{
    public function __construct(private readonly Cohorts $cohorts, private readonly CohortReports $reports) {}

    public function index(Request $request, string $organisation): JsonResponse
    {
        $member = $this->cohorts->manager($request->user(), $organisation);

        return response()->json([
            'data' => $this->cohorts->list($member)->map(fn (Cohort $c) => $this->brief($c) + ['joined' => (int) $c->joined_count])->values()->all(),
            'courses' => $this->cohorts->courseOptions($member)->values()->all(),
            'agreements' => $this->cohorts->agreementOptions($member)->values()->all(),
        ]);
    }

    public function store(Request $request, string $organisation): JsonResponse
    {
        $member = $this->cohorts->manager($request->user(), $organisation);
        $cohort = $this->cohorts->create($member, $this->validated($request, true));

        return response()->json(['data' => $this->full($cohort)], 201);
    }

    public function show(Request $request, string $organisation, string $cohort): JsonResponse
    {
        $member = $this->cohorts->manager($request->user(), $organisation);

        return response()->json(['data' => $this->full($this->cohorts->find($member, $cohort))]);
    }

    public function update(Request $request, string $organisation, string $cohort): JsonResponse
    {
        $member = $this->cohorts->manager($request->user(), $organisation);
        $this->cohorts->find($member, $cohort); // 404 before validation
        $this->cohorts->update($member, $cohort, $this->validated($request, false));

        return response()->json(['data' => $this->full($this->cohorts->find($member, $cohort))]);
    }

    public function open(Request $request, string $organisation, string $cohort): JsonResponse
    {
        return $this->step($request, $organisation, $cohort, fn ($m) => $this->cohorts->open($m, $cohort));
    }

    public function close(Request $request, string $organisation, string $cohort): JsonResponse
    {
        return $this->step($request, $organisation, $cohort, fn ($m) => $this->cohorts->close($m, $cohort));
    }

    public function archive(Request $request, string $organisation, string $cohort): JsonResponse
    {
        return $this->step($request, $organisation, $cohort, fn ($m) => $this->cohorts->archive($m, $cohort));
    }

    /** S5: the cohort link: on, off or replace. */
    public function link(Request $request, string $organisation, string $cohort): JsonResponse
    {
        $member = $this->cohorts->manager($request->user(), $organisation);
        $this->cohorts->find($member, $cohort);
        $data = $request->validate(['action' => ['required', Rule::in(['on', 'off', 'replace'])]]);
        $this->cohorts->link($member, $cohort, $data['action']);

        return response()->json(['data' => $this->full($this->cohorts->find($member, $cohort))]);
    }

    /** S4: the same answer whether or not accounts exist. */
    public function invite(Request $request, string $organisation, string $cohort): JsonResponse
    {
        $member = $this->cohorts->manager($request->user(), $organisation);
        $this->cohorts->find($member, $cohort);
        $data = $request->validate([
            'emails' => ['required', 'array', 'min:1', 'max:'.LearningCohortInvitation::MAX_PER_REQUEST],
            'emails.*' => ['required', 'string', 'email:rfc', 'max:190'],
        ], ['emails.*.email' => 'Each address must be a valid email address.', 'emails.max' => 'Invite at most 100 addresses at a time.']);
        $sent = $this->cohorts->invite($member, $cohort, $data['emails']);

        return response()->json(['data' => ['sent' => $sent], 'invitations' => $this->cohorts->invitations($this->cohorts->find($member, $cohort))->values()->all()]);
    }

    public function cancelInvitation(Request $request, string $organisation, string $cohort, string $invitation): JsonResponse
    {
        $member = $this->cohorts->manager($request->user(), $organisation);
        $this->cohorts->cancelInvitation($member, $cohort, $invitation);

        return response()->json(['data' => $this->cohorts->invitations($this->cohorts->find($member, $cohort))->values()->all()]);
    }

    /** S13: counts only. */
    public function reports(Request $request, string $organisation): JsonResponse
    {
        $this->cohorts->reader($request->user(), $organisation);

        return response()->json(['data' => $this->reports->organisation($organisation)]);
    }

    public function reportsCsv(Request $request, string $organisation): Response
    {
        $this->cohorts->reader($request->user(), $organisation);

        return response($this->reports->csv($this->reports->organisation($organisation)), 200, [
            'Content-Type' => 'text/csv; charset=UTF-8', 'Content-Disposition' => 'attachment; filename="ytp-learning-cohorts.csv"', 'Cache-Control' => 'no-store',
        ]);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, bool $creating): array
    {
        $need = $creating ? 'required' : 'sometimes';

        return $request->validate([
            'name' => [$need, 'string', 'min:3', 'max:120'],
            'note' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'places' => [$need, 'integer', 'min:1', 'max:'.Cohort::MAX_PLACES],
            'starts_on' => [$need, 'date_format:Y-m-d'],
            'ends_on' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
            'course_ids' => [$need, 'array', 'min:1', 'max:'.Cohort::MAX_COURSES],
            'course_ids.*' => ['required', 'uuid'],
            'agreement_id' => ['sometimes', 'nullable', 'uuid'],
        ], ['course_ids.min' => 'Choose at least one course.', 'course_ids.max' => 'Choose at most 10 courses.']);
    }

    private function step(Request $request, string $organisation, string $cohort, callable $move): JsonResponse
    {
        $member = $this->cohorts->manager($request->user(), $organisation);
        $move($member);

        return response()->json(['data' => $this->full($this->cohorts->find($member, $cohort))]);
    }

    /** @return array<string, mixed> */
    private function brief(Cohort $c): array
    {
        return [
            'id' => $c->id, 'name' => $c->name, 'status' => $c->status, 'places' => $c->places,
            'starts_on' => $c->starts_on->toDateString(), 'ends_on' => $c->ends_on?->toDateString(),
            'sponsor' => $c->sponsorName(),
        ];
    }

    /** @return array<string, mixed> */
    private function full(Cohort $c): array
    {
        $c->loadMissing(['courses']);
        $members = $this->cohorts->members($c);

        return $this->brief($c) + [
            'note' => $c->note, 'agreement_id' => $c->partner_agreement_id,
            'agreement_cancelled' => $c->sponsored() && ! (app(Sponsors::class)->brief($c->partner_agreement_id)['active'] ?? false),
            'courses' => $c->courses->map(fn ($course) => ['id' => $course->id])->values()->all(),
            'joined' => collect($members)->where('left', false)->count(),
            'link' => ['enabled' => $c->link_enabled, 'code' => $c->link_enabled ? $c->link_code : null],
            'members' => $members,
            'invitations' => $this->cohorts->invitations($c)->values()->all(),
        ];
    }
}
