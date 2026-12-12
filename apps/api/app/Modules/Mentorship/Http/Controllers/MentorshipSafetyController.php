<?php

namespace App\Modules\Mentorship\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Mentorship\Models\MentorshipAppeal;
use App\Modules\Mentorship\Models\MentorshipModerationAction;
use App\Modules\Mentorship\Models\MentorshipReport;
use App\Modules\Mentorship\Services\MentorshipModeration;
use App\Modules\Mentorship\Services\Reports;
use App\Modules\Mentorship\Services\Safeguarding;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * M7.9a (M7_9_PLAN §4.3, D-199): reporting and moderation notices for anyone in mentorship; the safeguarding
 * queue and moderation for staff (the routes carry the permissions; sections also check
 * `mentorship.safeguarding` in the service).
 */
class MentorshipSafetyController extends Controller
{
    public function __construct(
        private readonly Reports $reports,
        private readonly Safeguarding $safeguarding,
        private readonly MentorshipModeration $moderation,
    ) {}

    /* Anyone in mentorship ------------------------------------------------------------------------ */

    public function report(Request $request): JsonResponse
    {
        $data = $request->validate([
            'target_type' => ['required', Rule::in(MentorshipReport::TARGETS)],
            'target_id' => ['required', 'uuid'],
            'reason' => ['required', Rule::in(MentorshipReport::REASONS)],
            'details' => ['nullable', 'string', 'max:'.MentorshipReport::MAX_DETAILS],
            'also_block' => ['sometimes', 'boolean'],
        ]);
        $data['details'] = isset($data['details']) ? trim($data['details']) : null;
        $result = $this->reports->report($request->user(), $data);

        return response()->json(['data' => ['id' => $result['report']->id, 'blocked' => $result['blocked']]], 201);
    }

    public function notices(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->moderation->forPerson($request->user())]);
    }

    public function appeal(Request $request, string $action): JsonResponse
    {
        $data = $request->validate(['message' => ['required', 'string', 'max:'.MentorshipAppeal::MAX_MESSAGE, 'regex:/\S/']]);
        $appeal = $this->moderation->appeal($request->user(), $action, $data['message']);

        return response()->json(['data' => ['id' => $appeal->id, 'status' => $appeal->status]], 201);
    }

    /* Staff ------------------------------------------------------------------------------------------ */

    public function queue(Request $request): JsonResponse
    {
        $status = $request->query('status', MentorshipReport::OPEN);
        abort_unless(in_array($status, [MentorshipReport::OPEN, MentorshipReport::ACTIONED, MentorshipReport::DISMISSED], true), 422);

        return response()->json(['data' => $this->safeguarding->queue($status)]);
    }

    public function show(Request $request, string $report): JsonResponse
    {
        $data = $this->safeguarding->show($request->user(), $report);
        if ($request->user()->hasPermission('mentorship.safeguarding')) {
            $data['views'] = $this->safeguarding->views($report);
        }

        return response()->json(['data' => $data]);
    }

    public function section(Request $request, string $report, string $section): JsonResponse
    {
        return response()->json(['data' => $this->safeguarding->section($request->user(), $report, $section)]);
    }

    public function dismiss(Request $request, string $report): JsonResponse
    {
        $this->safeguarding->dismiss($request->user(), $report);

        return response()->json(['data' => ['status' => MentorshipReport::DISMISSED]]);
    }

    public function staffModeration(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->moderation->staffLists($request->user())]);
    }

    public function act(Request $request): JsonResponse
    {
        $data = $request->validate([
            'action' => ['required', Rule::in(array_keys(MentorshipModerationAction::ACTIONS))],
            'target_id' => ['required', 'uuid'],
            'reason' => ['required', 'string', 'max:'.MentorshipModerationAction::MAX_REASON, 'regex:/\S/'],
            'report_id' => ['nullable', 'uuid'],
        ]);
        $action = $this->moderation->act($request->user(), $data);

        return response()->json(['data' => ['id' => $action->id, 'action' => $action->action]], 201);
    }

    public function decide(Request $request, string $appeal): JsonResponse
    {
        $data = $request->validate([
            'decision' => ['required', Rule::in(['upheld', 'overturned'])],
            'reason' => ['required', 'string', 'max:1000', 'regex:/\S/'],
        ]);
        $decided = $this->moderation->decideAppeal($request->user(), $appeal, $data['decision'], $data['reason']);

        return response()->json(['data' => ['id' => $decided->id, 'status' => $decided->status]]);
    }
}
