<?php

namespace App\Modules\Talent\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Talent\Http\Requests\SaveTalentProfileRequest;
use App\Modules\Talent\Moderation\Models\ModerationAppeal;
use App\Modules\Talent\Moderation\Services\ModerationAppeals;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Moderator review of appeals (content.moderate). The queue is pseudonymous:
 * no user id, name or email. Deciding never lifts the global restriction.
 * This controller must not read profile entries (architecture test).
 */
class ModerationAppealController extends Controller
{
    public function __construct(private readonly ModerationAppeals $appeals) {}

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate(['status' => ['nullable', Rule::in(['pending', 'upheld', 'exception_granted', 'withdrawn', 'superseded'])]]);
        $rows = ModerationAppeal::where('status', $data['status'] ?? 'pending')->orderBy('created_at')->paginate(25);

        return response()->json([
            'data' => collect($rows->items())->map(fn (ModerationAppeal $a) => ModerationAppeals::presentForModerator($a))->values(),
            'meta' => ['current_page' => $rows->currentPage(), 'last_page' => $rows->lastPage(), 'total' => $rows->total(), 'per_page' => $rows->perPage()],
        ]);
    }

    public function uphold(Request $request, string $appeal): JsonResponse
    {
        $data = $request->validate($this->noteRules());
        $model = $this->appeals->uphold($request->user(), ModerationAppeal::findOrFail($appeal),
            $this->clean($data['decision_note_for_owner'] ?? null), $this->clean($data['internal_note'] ?? null));

        return response()->json(['data' => ModerationAppeals::presentForModerator($model->fresh())]);
    }

    public function grantException(Request $request, string $appeal): JsonResponse
    {
        $data = $request->validate(['rationale' => ['required', 'string', 'min:2', 'max:500']] + $this->noteRules());
        $this->appeals->grantException($request->user(), ModerationAppeal::findOrFail($appeal), (string) $this->clean($data['rationale']),
            $this->clean($data['decision_note_for_owner'] ?? null), $this->clean($data['internal_note'] ?? null));

        return response()->json(['data' => ModerationAppeals::presentForModerator(ModerationAppeal::findOrFail($appeal))]);
    }

    /** @return array<string, mixed> */
    private function noteRules(): array
    {
        return [
            'decision_note_for_owner' => ['nullable', 'string', 'max:500'],
            'internal_note' => ['nullable', 'string', 'max:500'],
        ];
    }

    private function clean(?string $value): ?string
    {
        return $value === null ? null : SaveTalentProfileRequest::plainText($value);
    }
}
