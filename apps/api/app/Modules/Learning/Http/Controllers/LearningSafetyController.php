<?php

namespace App\Modules\Learning\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Learning\Models\LearningAppeal as Appeal;
use App\Modules\Learning\Models\LearningNoticePreference as Preference;
use App\Modules\Learning\Models\LearningReport as Report;
use App\Modules\Learning\Services\LearningModeration;
use App\Modules\Learning\Services\LearningReports;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * The signed-in person's side of learning safety and notices (M8.10, D-262): reporting a course, item or provider
 * (N6, N7), the moderation notices about providers they speak for, with one appeal each (N11), and "Emails about
 * learning" (N2, N3). The learning notification list itself comes through the shared notification routes (N1).
 */
class LearningSafetyController extends Controller
{
    public function __construct(private readonly LearningReports $reports, private readonly LearningModeration $moderation) {}

    public function report(Request $request): JsonResponse
    {
        $data = $request->validate([
            'target_type' => ['required', Rule::in(Report::TARGETS)],
            'target_id' => ['required', 'uuid'],
            'reason' => ['required', Rule::in(array_keys(Report::REASONS))],
            'details' => ['nullable', 'string', 'max:'.Report::MAX_DETAILS],
        ]);
        $report = $this->reports->report($request->user(), $data);

        return response()->json(['data' => [
            'id' => $report->id, 'status' => $report->status,
            'message' => 'Thank you. YTP will look at your report. The provider is not told who reported.',
        ]], 201);
    }

    public function notices(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->moderation->forPerson($request->user())]);
    }

    public function appeal(Request $request, string $action): JsonResponse
    {
        // Someone else's (or an unknown) action is a 404 before anything about the request is checked.
        abort_unless($this->moderation->concerns($request->user(), $action), 404);
        $data = $request->validate(['message' => ['required', 'string', 'max:'.Appeal::MAX_MESSAGE]]);
        abort_if(trim($data['message']) === '', 422, 'Say why you think the decision is wrong.');
        $appeal = $this->moderation->appeal($request->user(), $action, $data['message']);

        return response()->json(['data' => ['id' => $appeal->id, 'status' => $appeal->status]], 201);
    }

    public function preferences(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->state($request->user())]);
    }

    public function updatePreferences(Request $request): JsonResponse
    {
        $rules = [];
        foreach (Preference::GROUPS as $group) {
            $rules["email.{$group}"] = ['sometimes', 'boolean'];
        }
        $data = $request->validate(['email' => ['required', 'array']] + $rules);
        foreach (Preference::GROUPS as $group) {
            if (array_key_exists($group, $data['email'])) {
                Preference::updateOrCreate(['user_id' => $request->user()->id, 'notice_group' => $group], ['email' => (bool) $data['email'][$group]]);
            }
        }

        return response()->json(['data' => $this->state($request->user())]);
    }

    /** @return array<string, mixed> */
    private function state(User $user): array
    {
        $off = Preference::where('user_id', $user->id)->where('email', false)->pluck('notice_group')->all();

        return [
            'groups' => collect(Preference::GROUPS)->map(fn (string $g) => ['group' => $g, 'label' => Preference::LABELS[$g], 'email' => ! in_array($g, $off, true)])->values(),
            'always_emailed' => 'Cohort invitations, YTP moderation decisions, and changes to your certificates are always emailed.',
        ];
    }
}
