<?php

namespace App\Modules\Talent\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Talent\Http\Requests\SaveTalentProfileRequest;
use App\Modules\Talent\Moderation\Models\ModerationAppeal;
use App\Modules\Talent\Moderation\Models\ModerationRedactionRequest;
use App\Modules\Talent\Moderation\Services\ModerationRedactions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Two-person redaction requests (content.moderate; deciding also needs
 * moderation.redaction.approve). Responses never contain the wording or the
 * appellant's identity, and this controller does not read profile entries.
 */
class ModerationRedactionController extends Controller
{
    public function __construct(private readonly ModerationRedactions $redactions) {}

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate(['status' => ['nullable', Rule::in(['pending', 'approved', 'rejected', 'cancelled'])]]);
        $rows = ModerationRedactionRequest::where('status', $data['status'] ?? 'pending')
            ->orderBy('requested_at', ($data['status'] ?? 'pending') === 'pending' ? 'asc' : 'desc')
            ->paginate(25);
        $appeals = ModerationAppeal::whereIn('id', $rows->pluck('appeal_id'))->get(['id', 'case_reference', 'user_id', 'entry_type', 'status', 'redacted_at'])->keyBy('id');
        $staff = User::whereIn('id', $rows->pluck('requested_by')->merge($rows->pluck('decided_by'))->filter()->unique())->get(['id', 'first_name', 'last_name'])->keyBy('id');

        return response()->json([
            'data' => $rows->getCollection()->map(fn (ModerationRedactionRequest $r) => $this->present($r, $appeals->get($r->appeal_id), $staff))->values(),
            'meta' => ['current_page' => $rows->currentPage(), 'last_page' => $rows->lastPage(), 'total' => $rows->total()],
        ]);
    }

    public function store(Request $request, string $appeal): JsonResponse
    {
        $data = $request->validate([
            'redaction_reason' => ['required', Rule::in(ModerationRedactions::REASONS)],
            'request_rationale' => ['required', 'string', 'min:10', 'max:500'],
        ]);
        $created = $this->redactions->request($request->user(), $appeal, $data['redaction_reason'], $this->rationale($data['request_rationale'], 'request_rationale'));

        return response()->json(['data' => $this->presentOne($created)], 201);
    }

    public function approve(Request $request, string $redactionRequest): JsonResponse
    {
        return response()->json(['data' => $this->presentOne($this->redactions->approve($request->user(), $redactionRequest, $this->decisionRationale($request)))]);
    }

    public function reject(Request $request, string $redactionRequest): JsonResponse
    {
        return response()->json(['data' => $this->presentOne($this->redactions->reject($request->user(), $redactionRequest, $this->decisionRationale($request)))]);
    }

    public function cancel(Request $request, string $redactionRequest): JsonResponse
    {
        return response()->json(['data' => $this->presentOne($this->redactions->cancel($request->user(), $redactionRequest))]);
    }

    private function decisionRationale(Request $request): string
    {
        $data = $request->validate(['rationale' => ['required', 'string', 'min:10', 'max:500']]);

        return $this->rationale($data['rationale'], 'rationale');
    }

    private function rationale(string $value, string $field): string
    {
        $clean = (string) SaveTalentProfileRequest::plainText($value);
        if (mb_strlen($clean) < 10) {
            throw ValidationException::withMessages([$field => 'Give a rationale of at least 10 characters.']);
        }

        return $clean;
    }

    private function presentOne(ModerationRedactionRequest $r): array
    {
        $r = $r->fresh();
        $staff = User::whereIn('id', array_filter([$r->requested_by, $r->decided_by]))->get(['id', 'first_name', 'last_name'])->keyBy('id');

        return $this->present($r, ModerationAppeal::find($r->appeal_id), $staff);
    }

    /** @param  Collection<string, User>  $staff */
    private function present(ModerationRedactionRequest $r, ?ModerationAppeal $appeal, $staff): array
    {
        $person = fn (?string $id) => $id === null ? null
            : ['id' => $id, 'name' => trim(($staff->get($id)?->first_name ?? '').' '.($staff->get($id)?->last_name ?? '')) ?: null];

        return [
            'id' => $r->id,
            'case_reference' => $appeal?->case_reference,
            'entry_type' => $appeal?->entry_type,
            'appeal_status' => $appeal?->status,
            'wording_redacted' => $appeal?->redacted_at !== null,
            'redaction_reason' => $r->redaction_reason,
            'request_rationale' => $r->request_rationale,
            'status' => $r->status,
            'requested_by' => $person($r->requested_by),
            'requested_at' => $r->requested_at?->toIso8601String(),
            'decided_by' => $person($r->decided_by),
            'decided_at' => $r->decided_at?->toIso8601String(),
            'decision_rationale' => $r->decision_rationale,
            'approval_available' => $r->status === 'pending' ? $this->redactions->approvalAvailable($r, $appeal?->user_id) : null,
        ];
    }
}
