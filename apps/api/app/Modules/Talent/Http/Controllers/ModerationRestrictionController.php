<?php

namespace App\Modules\Talent\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Talent\Http\Requests\SaveTalentProfileRequest;
use App\Modules\Talent\Moderation\Models\ContentRestriction;
use App\Modules\Talent\Moderation\Models\ContentRestrictionReasonChange;
use App\Modules\Talent\Moderation\Services\ContentRestrictions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Moderator management of exact-wording restrictions (M2_PLAN §1c; routes
 * need content.moderate, held only by iaz_admin and super_admin). Responses
 * never include usage counts or anything about who uses a wording.
 */
class ModerationRestrictionController extends Controller
{
    public function __construct(private readonly ContentRestrictions $restrictions) {}

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate(['status' => ['nullable', Rule::in(['active', 'lifted'])], 'kind' => ['nullable', Rule::in(ContentRestriction::KINDS)]]);
        $rows = ContentRestriction::query()
            ->when($data['status'] ?? 'active', fn ($q, $s) => $q->where('status', $s))
            ->when($data['kind'] ?? null, fn ($q, $k) => $q->where('kind', $k))
            ->orderByDesc('restricted_at')->paginate(25);

        return response()->json([
            'data' => collect($rows->items())->map(fn (ContentRestriction $r) => $this->present($r)),
            'meta' => ['current_page' => $rows->currentPage(), 'last_page' => $rows->lastPage(), 'total' => $rows->total(), 'per_page' => $rows->perPage()],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'kind' => ['required', Rule::in(ContentRestriction::KINDS)],
            'term' => ['required', 'string', 'max:80'],
            'reason' => ['required', Rule::in(ContentRestriction::REASONS)],
            'internal_note' => ['nullable', 'string', 'max:500'],
            'confirm_catalogue_overlap' => ['sometimes', 'boolean'],
        ]);
        $restriction = $this->restrictions->restrict(
            $request->user(), $data['kind'], (string) SaveTalentProfileRequest::plainText($data['term']), $data['reason'],
            isset($data['internal_note']) ? SaveTalentProfileRequest::plainText($data['internal_note']) : null,
            (bool) ($data['confirm_catalogue_overlap'] ?? false),
        );

        // Same status and shape whether or not anyone uses the wording (rule 10).
        return response()->json(['data' => $this->present($restriction)], 200);
    }

    public function correctReason(Request $request, string $restriction): JsonResponse
    {
        $data = $request->validate([
            'reason' => ['required', Rule::in(ContentRestriction::REASONS)],
            'rationale' => ['required', 'string', 'min:2', 'max:500'],
        ]);
        $model = $this->restrictions->correctReason($request->user(), ContentRestriction::findOrFail($restriction), $data['reason'], (string) SaveTalentProfileRequest::plainText($data['rationale']));

        return response()->json(['data' => $this->present($model)]);
    }

    public function lift(Request $request, string $restriction): JsonResponse
    {
        $data = $request->validate([
            'confirm' => ['required', 'accepted'],
            'internal_note' => ['nullable', 'string', 'max:500'],
        ]);
        $model = $this->restrictions->lift($request->user(), ContentRestriction::findOrFail($restriction),
            isset($data['internal_note']) ? SaveTalentProfileRequest::plainText($data['internal_note']) : null);

        return response()->json(['data' => $this->present($model)]);
    }

    /** @return array<string, mixed> */
    private function present(ContentRestriction $r): array
    {
        return [
            'id' => $r->id,
            'kind' => $r->kind,
            'term' => $r->term_key,
            'reason' => $r->reason,
            'internal_note' => $r->internal_note,
            'status' => $r->status,
            'restricted_at' => $r->restricted_at?->toIso8601ZuluString(),
            'lifted_at' => $r->lifted_at?->toIso8601ZuluString(),
            'reason_history' => ContentRestrictionReasonChange::where('restriction_id', $r->id)->orderBy('changed_at')->get()
                ->map(fn ($c) => ['previous_reason' => $c->previous_reason, 'new_reason' => $c->new_reason, 'rationale' => $c->rationale, 'changed_at' => $c->changed_at?->toIso8601ZuluString()]),
        ];
    }
}
