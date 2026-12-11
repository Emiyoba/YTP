<?php

namespace App\Modules\Mentorship\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Mentorship\Models\MentorshipAgreement as Agreement;
use App\Modules\Mentorship\Models\MentorshipRequest;
use App\Modules\Mentorship\Services\Agreements;
use App\Modules\Mentorship\Services\Mentorships;
use App\Modules\Mentorship\Services\MentorshipWork;
use App\Modules\Mentorship\Services\Milestones;
use App\Modules\Mentorship\Services\WorkPresenter;
use App\Modules\Talent\Http\Requests\SaveTalentProfileRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** One mentorship, for its mentor and mentee (M7.5a §4.2, §4.3, D-161): pause, the agreement and milestones. */
class MentorshipWorkController extends Controller
{
    public function __construct(
        private readonly MentorshipWork $work,
        private readonly Mentorships $mentorships,
        private readonly Agreements $agreements,
        private readonly Milestones $milestones,
        private readonly WorkPresenter $present,
    ) {}

    public function show(Request $request, string $mentorship): JsonResponse
    {
        return $this->detail($request, $mentorship);
    }

    public function pause(Request $request, string $mentorship): JsonResponse
    {
        $data = $request->validate(['note' => ['nullable', 'string', 'max:500']]);
        $this->mentorships->pause($request->user(), $mentorship, false, $this->plain($data['note'] ?? null));

        return $this->detail($request, $mentorship);
    }

    public function resume(Request $request, string $mentorship): JsonResponse
    {
        $this->mentorships->pause($request->user(), $mentorship, true, null);

        return $this->detail($request, $mentorship);
    }

    public function proposeAgreement(Request $request, string $mentorship): JsonResponse
    {
        $data = $request->validate([
            'frequency' => ['required', Rule::in(MentorshipRequest::FREQUENCIES)],
            'communication' => ['nullable', 'string', 'max:300'],
            'expected_months' => ['required', 'integer', Rule::in(MentorshipRequest::DURATIONS)],
            'ground_rules' => ['required', 'string', 'min:20', 'max:1000'],
            'goals' => ['required', 'array', 'min:1', 'max:'.Agreement::MAX_GOALS],
            'goals.*.id' => ['nullable', 'uuid'],
            'goals.*.title' => ['required', 'string', 'min:3', 'max:150'],
            'goals.*.description' => ['nullable', 'string', 'max:500'],
        ]);
        $data['communication'] = $this->plain($data['communication'] ?? null);
        $data['ground_rules'] = (string) $this->plain($data['ground_rules']);
        foreach ($data['goals'] as $i => $goal) {
            $data['goals'][$i]['title'] = (string) $this->plain($goal['title']);
            $data['goals'][$i]['description'] = $this->plain($goal['description'] ?? null);
        }
        [, $warning] = $this->agreements->propose($request->user(), $mentorship, $data);

        return $this->detail($request, $mentorship, $warning, 201);
    }

    public function acceptAgreement(Request $request, string $agreement): JsonResponse
    {
        $accepted = $this->agreements->accept($request->user(), $agreement);

        return $this->detail($request, $accepted->mentorship_id);
    }

    public function requestChanges(Request $request, string $agreement): JsonResponse
    {
        $data = $request->validate(['comment' => ['required', 'string', 'min:5', 'max:500']]);
        $answered = $this->agreements->requestChanges($request->user(), $agreement, (string) $this->plain($data['comment']));

        return $this->detail($request, $answered->mentorship_id);
    }

    public function createMilestone(Request $request, string $goal): JsonResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'min:3', 'max:150'],
            'done_means' => ['nullable', 'string', 'max:500'],
            'due_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:today'],
        ]);
        $data['title'] = (string) $this->plain($data['title']);
        $data['done_means'] = $this->plain($data['done_means'] ?? null);
        $milestone = $this->milestones->create($request->user(), $goal, $data);

        return $this->detail($request, $milestone->mentorship_id, null, 201);
    }

    public function milestoneAction(Request $request, string $milestone, string $action): JsonResponse
    {
        abort_unless(in_array($action, Milestones::ACTIONS, true), 404);
        $data = $request->validate(['comment' => ['nullable', 'string', 'max:500']]);
        $changed = $this->milestones->act($request->user(), $milestone, $action, $this->plain($data['comment'] ?? null));

        return $this->detail($request, $changed->mentorship_id);
    }

    private function detail(Request $request, string $mentorshipId, ?string $warning = null, int $status = 200): JsonResponse
    {
        $mentorship = $this->work->mentorship($request->user(), $mentorshipId);

        return response()->json(['data' => $this->present->mentorship($request->user(), $mentorship), 'online_only_warning' => $warning], $status);
    }

    private function plain(?string $text): ?string
    {
        if ($text === null) {
            return null;
        }
        $clean = trim(SaveTalentProfileRequest::plainText($text));

        return $clean === '' ? null : $clean;
    }
}
