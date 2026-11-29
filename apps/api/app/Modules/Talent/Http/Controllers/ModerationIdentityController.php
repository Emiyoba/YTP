<?php

namespace App\Modules\Talent\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Talent\Http\Requests\SaveTalentProfileRequest;
use App\Modules\Talent\Moderation\Models\ModerationAppeal;
use App\Modules\Talent\Moderation\Models\ModerationIdentityAccess;
use App\Modules\Talent\Moderation\Services\IdentityAccess;
use App\Modules\Talent\Moderation\Services\IdentityNoticeReleaser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Identity reveal and delayed owner notices (content.moderate). Identity is
 * returned ONLY by reveal(); the notice list never contains the appellant's
 * identity. This controller does not read profile entries.
 */
class ModerationIdentityController extends Controller
{
    public function __construct(
        private readonly IdentityAccess $identity,
        private readonly IdentityNoticeReleaser $releaser,
    ) {}

    public function reveal(Request $request, string $appeal): JsonResponse
    {
        $data = $request->validate([
            'reason' => ['required', 'string', 'min:10', 'max:500'],
            'delay_notice' => ['sometimes', 'array'],
            'delay_notice.basis' => ['required_with:delay_notice', Rule::in(['legal', 'safety'])],
            'delay_notice.reason' => ['required_with:delay_notice', 'string', 'min:1', 'max:500'],
        ]);
        $reason = (string) SaveTalentProfileRequest::plainText($data['reason']);
        if (mb_strlen($reason) < 10) {
            return response()->json(['message' => 'Give a reason of at least 10 characters.', 'errors' => ['reason' => ['Give a reason of at least 10 characters.']]], 422);
        }
        $delay = isset($data['delay_notice'])
            ? ['basis' => $data['delay_notice']['basis'], 'reason' => (string) SaveTalentProfileRequest::plainText($data['delay_notice']['reason'])]
            : null;
        $result = $this->identity->reveal($request->user(), ModerationAppeal::findOrFail($appeal), $reason, $delay);

        return response()->json([
            'data' => [
                'case_reference' => ModerationAppeal::findOrFail($appeal)->case_reference,
                'identity' => $result['identity'],
                'notice' => $this->presentNotice($result['access']->fresh()),
            ],
        ]);
    }

    public function notices(Request $request): JsonResponse
    {
        $this->releaser->releaseDue(); // read-time backstop
        $data = $request->validate(['status' => ['nullable', Rule::in(['delayed', 'sent', 'not_deliverable'])]]);
        $status = $data['status'] ?? 'delayed';
        $rows = ModerationIdentityAccess::where('notice_status', $status)
            ->orderBy($status === 'delayed' ? 'delay_review_due_at' : 'created_at', $status === 'delayed' ? 'asc' : 'desc')
            ->paginate(25);

        return response()->json([
            'data' => collect($rows->items())->map(fn (ModerationIdentityAccess $a) => $this->presentNotice($a))->values(),
            'meta' => ['current_page' => $rows->currentPage(), 'last_page' => $rows->lastPage(), 'total' => $rows->total(), 'per_page' => $rows->perPage()],
        ]);
    }

    public function renew(Request $request, string $notice): JsonResponse
    {
        $data = $request->validate([
            'basis' => ['required', Rule::in(['legal', 'safety'])],
            'justification' => ['required', 'string', 'min:2', 'max:500'],
        ]);
        $access = $this->identity->renew($request->user(), ModerationIdentityAccess::findOrFail($notice), $data['basis'], (string) SaveTalentProfileRequest::plainText($data['justification']));

        return response()->json(['data' => $this->presentNotice($access->fresh())]);
    }

    public function release(Request $request, string $notice): JsonResponse
    {
        $access = $this->identity->release($request->user(), ModerationIdentityAccess::findOrFail($notice));

        return response()->json(['data' => $this->presentNotice($access->fresh())]);
    }

    /** @return array<string, mixed> no appellant identity */
    private function presentNotice(ModerationIdentityAccess $a): array
    {
        $dueSoon = $a->notice_status === 'delayed' && $a->delay_review_due_at !== null && $a->delay_review_due_at->lessThanOrEqualTo(now()->addDays(7));

        return [
            'id' => $a->id,
            'case_reference' => ModerationAppeal::whereKey($a->appeal_id)->value('case_reference'),
            'accessed_at' => $a->created_at?->toIso8601ZuluString(),
            'reason' => $a->reason,
            'notice_status' => $a->notice_status,
            'delay_basis' => $a->delay_basis,
            'delay_reason' => $a->delay_reason,
            'delay_review_due_at' => $a->delay_review_due_at?->toIso8601ZuluString(),
            'review_due_soon' => $dueSoon,
            'release_type' => $a->release_type,
            'notified_at' => $a->notified_at?->toIso8601ZuluString(),
        ];
    }
}
