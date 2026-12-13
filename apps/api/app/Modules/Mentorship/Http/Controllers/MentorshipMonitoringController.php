<?php

namespace App\Modules\Mentorship\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Mentorship\Models\MentorshipCheckin;
use App\Modules\Mentorship\Models\MentorshipFeedback;
use App\Modules\Mentorship\Models\MentorshipSetting;
use App\Modules\Mentorship\Services\CheckIns;
use App\Modules\Mentorship\Services\Feedback;
use App\Modules\Mentorship\Services\MentorshipSettings;
use App\Modules\Mentorship\Services\Monitoring;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** M7.9b (M7_9_PLAN §4.3, D-202): feedback, check-ins, the mentor's feedback summary, monitoring and settings. */
class MentorshipMonitoringController extends Controller
{
    public function __construct(
        private readonly Feedback $feedback,
        private readonly CheckIns $checkins,
        private readonly Monitoring $monitoring,
        private readonly MentorshipSettings $settings,
    ) {}

    public function pendingFeedback(Request $request, string $mentorship): JsonResponse
    {
        return response()->json(['data' => $this->feedback->pending($request->user(), $mentorship)]);
    }

    public function sessionFeedback(Request $request, string $session): JsonResponse
    {
        $this->feedback->forSession($request->user(), $session, $this->scores($request, false));

        return response()->json(['data' => ['saved' => true]], 201);
    }

    public function endFeedback(Request $request, string $mentorship): JsonResponse
    {
        $this->feedback->forEnd($request->user(), $mentorship, $this->scores($request, true));

        return response()->json(['data' => ['saved' => true]], 201);
    }

    public function feedbackSummary(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->feedback->summaryFor($request->user())]);
    }

    public function checkins(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->checkins->openFor($request->user())]);
    }

    public function answerCheckin(Request $request, string $checkin): JsonResponse
    {
        $data = $request->validate([
            'answer' => ['nullable', Rule::in(MentorshipCheckin::ANSWERS)],
            'comment' => ['nullable', 'string', 'max:'.MentorshipCheckin::MAX_COMMENT],
        ]);
        $row = $this->checkins->answer($request->user(), $checkin, $data['answer'] ?? null, $data['comment'] ?? null);

        return response()->json(['data' => ['id' => $row->id, 'answered' => $row->answered_at !== null]]);
    }

    public function overview(): JsonResponse
    {
        return response()->json(['data' => $this->monitoring->overview()]);
    }

    public function detail(Request $request, string $mentorship): JsonResponse
    {
        return response()->json(['data' => $this->monitoring->detail($request->user(), $mentorship)]);
    }

    public function followUp(Request $request, string $checkin): JsonResponse
    {
        $data = $request->validate(['note' => ['required', 'string', 'max:500']]);
        $this->checkins->followUp($request->user(), $checkin, $data['note']);

        return response()->json(['data' => $this->monitoring->overview()]);
    }

    public function showSettings(): JsonResponse
    {
        return response()->json(['data' => $this->settings->all()]);
    }

    public function updateSettings(Request $request): JsonResponse
    {
        $rules = [];
        foreach (MentorshipSetting::KEYS as $key => [, $min, $max]) {
            $rules[$key] = ['required', 'integer', "min:{$min}", "max:{$max}"];
        }

        return response()->json(['data' => $this->settings->update($request->user(), $request->validate($rules))]);
    }

    /** @return array<string, mixed> */
    private function scores(Request $request, bool $end): array
    {
        $rules = ['comment' => ['nullable', 'string', 'max:'.MentorshipFeedback::MAX_COMMENT]];
        foreach (MentorshipFeedback::SCORES as $score) {
            $rules[$score] = ['required', 'integer', 'between:1,5'];
        }
        if ($end) {
            $rules['objectives_met'] = ['required', Rule::in(MentorshipFeedback::OBJECTIVES)];
        }

        return $request->validate($rules);
    }
}
