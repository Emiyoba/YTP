<?php

namespace App\Modules\Learning\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Learning\Models\LearningCohort as Cohort;
use App\Modules\Learning\Models\LearningCohortInvitation as Invitation;
use App\Modules\Learning\Models\LearningCohortMember as Member;
use App\Modules\Learning\Services\CohortJoining;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * M8.9 (D-258): a learner's cohort invitations, joining by link, and their cohorts. Only the invitee or member gets
 * an answer; anyone else 404.
 */
class LearnerCohortController extends Controller
{
    public function __construct(private readonly CohortJoining $joining) {}

    public function invitations(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->joining->invitations($request->user())->map(fn (Invitation $i) => [
            'id' => $i->id, 'expires_at' => $i->expires_at->toIso8601ZuluString(),
        ] + self::cohort($i->cohort))->values()->all()]);
    }

    public function accept(Request $request, string $invitation): JsonResponse
    {
        $member = $this->joining->accept($request->user(), $invitation);

        return response()->json(['data' => $this->member($member)]);
    }

    public function decline(Request $request, string $invitation): JsonResponse
    {
        $this->joining->decline($request->user(), $invitation);

        return response()->json(['data' => ['declined' => true]]);
    }

    /** S5: what the link leads to, shown before joining. */
    public function showLink(Request $request, string $code): JsonResponse
    {
        $cohort = $this->joining->byCode($code);
        $joined = Member::where('cohort_id', $cohort->id)->where('user_id', $request->user()->id)->whereNull('left_at')->exists();

        return response()->json(['data' => self::cohort($cohort) + ['joined' => $joined]]);
    }

    public function joinLink(Request $request, string $code): JsonResponse
    {
        return response()->json(['data' => $this->member($this->joining->joinByCode($request->user(), $code))]);
    }

    public function index(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->joining->mine($request->user())->map(fn (Member $m) => $this->member($m))->values()->all()]);
    }

    public function leave(Request $request, string $cohort): JsonResponse
    {
        $this->joining->leave($request->user(), $cohort);

        return response()->json(['data' => ['left' => true]]);
    }

    /** @return array<string, mixed> */
    private function member(Member $m): array
    {
        $m->loadMissing(['cohort.organisation', 'cohort.courses']);

        return ['joined_at' => $m->joined_at->toIso8601ZuluString()] + self::cohort($m->cohort);
    }

    /** S9: the cohort as a learner sees it, with what is shared. */
    public static function cohort(Cohort $c): array
    {
        $c->loadMissing(['organisation', 'courses']);

        return [
            'cohort' => [
                'id' => $c->id, 'name' => $c->name, 'note' => $c->note, 'organisation' => $c->organisation->name, 'status' => $c->status,
                'starts_on' => $c->starts_on->toDateString(), 'ends_on' => $c->ends_on?->toDateString(), 'sponsor' => $c->sponsorName(),
                'courses' => $c->courses->map(fn ($course) => [
                    'slug' => $course->slug,
                    'title' => (string) DB::table('learning_course_versions')->where('course_id', $course->id)->where('status', 'published')->value('title'),
                ])->filter(fn ($x) => $x['title'] !== '')->values()->all(),
                'shared' => CohortJoining::shared($c),
            ],
        ];
    }
}
