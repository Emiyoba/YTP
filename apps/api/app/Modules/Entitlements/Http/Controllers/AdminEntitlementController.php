<?php

namespace App\Modules\Entitlements\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Entitlements\Models\EntitlementDefinition;
use App\Modules\Entitlements\Models\EntitlementGrant;
use App\Modules\Entitlements\Models\EntitlementRequest;
use App\Modules\Entitlements\Models\PartnerAgreement;
use App\Modules\Entitlements\Services\EntitlementRefused;
use App\Modules\Entitlements\Services\EntitlementRequests;
use App\Modules\Entitlements\Services\Entitlements;
use App\Modules\Entitlements\Services\Grants;
use App\Modules\Entitlements\Services\UsageReport;
use App\Modules\Opportunities\Models\Organisation;
use App\Modules\Opportunities\Models\TalentInvitation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

/**
 * Staff screens for allowances (M5a §1.4, D-139): the feature catalogue, partner agreements,
 * individual grants, organisations' requests and the usage report. Seeing needs entitlements.view;
 * requesting, adding, removing and revoking need entitlements.grants.manage; approving needs
 * finance.approve and a different person. Never shows a young person (E10).
 */
class AdminEntitlementController extends Controller
{
    public function __construct(
        private readonly Grants $grants,
        private readonly EntitlementRequests $requests,
        private readonly Entitlements $entitlements,
    ) {}

    public function index(Request $request): JsonResponse
    {
        return response()->json(['data' => [
            'catalogue' => $this->entitlements->catalogue()->map(fn (EntitlementDefinition $d) => [
                'code' => $d->code, 'name' => $d->name, 'description' => $d->description, 'kind' => $d->kind,
                'subject' => $d->subject, 'free_value' => $d->free_value, 'period' => $d->period, 'max_value' => $d->max_value, 'unit' => $d->unit,
            ])->values(),
            'waiting' => [
                'requests' => EntitlementRequest::where('status', EntitlementRequest::OPEN)->count(),
                'grants' => EntitlementGrant::where('status', EntitlementGrant::REQUESTED)->count(),
                'agreements' => PartnerAgreement::where('status', PartnerAgreement::REQUESTED)->count(),
                'cancellations' => PartnerAgreement::where('status', PartnerAgreement::APPROVED)->whereNotNull('cancel_requested_at')->count(),
            ],
            'you' => [
                'id' => $request->user()->id,
                'can_manage' => $request->user()->can('entitlements.grants.manage'),
                'can_approve' => $request->user()->can('finance.approve'),
            ],
        ]]);
    }

    /** Individual and sponsored grants, by source, searchable by organisation or person. */
    public function grants(Request $request): JsonResponse
    {
        $data = $request->validate([
            'source' => ['nullable', Rule::in(EntitlementGrant::SOURCES)],
            'status' => ['nullable', Rule::in(['requested', 'current', 'ended', 'rejected', 'cancelled'])],
            'q' => ['nullable', 'string', 'max:120'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);
        $q = isset($data['q']) ? '%'.addcslashes(trim($data['q']), '%_\\').'%' : null;
        $page = EntitlementGrant::with(['definition', 'agreement', 'organisation:id,name'])
            ->when($data['source'] ?? null, fn ($w, $s) => $w->where('source', $s))
            ->when($data['status'] ?? null, fn ($w, $s) => match ($s) {
                'current' => $w->where('status', EntitlementGrant::APPROVED)->whereNull('revoked_at')->where('ends_at', '>', now()),
                'ended' => $w->where('status', EntitlementGrant::APPROVED)->where(fn ($e) => $e->whereNotNull('revoked_at')->orWhere('ends_at', '<=', now())),
                default => $w->where('status', $s),
            })
            ->when($q, fn ($w) => $w->where(fn ($s) => $s
                ->whereIn('organisation_id', Organisation::where('name', 'ilike', $q)->select('id'))
                ->orWhereIn('user_id', User::where(fn ($u) => $u->where('email', 'ilike', $q)
                    ->orWhereRaw("concat_ws(' ', first_name, last_name) ilike ?", [$q]))->select('id'))))
            ->orderByRaw("status = 'requested' desc")->orderByDesc('created_at')->paginate(25, ['*'], 'page', (int) ($data['page'] ?? 1));

        return response()->json([
            'data' => collect($page->items())->map(fn (EntitlementGrant $g) => $this->presentGrant($g))->all(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    public function storeGrant(Request $request): JsonResponse
    {
        $data = $request->validate([
            'holder' => ['required', Rule::in(['organisation', 'person'])],
            'organisation_id' => ['required_if:holder,organisation', 'nullable', 'uuid'],
            'user_id' => ['required_if:holder,person', 'nullable', 'uuid'],
            'feature' => ['required', 'string', 'max:60'],
            'source' => ['required', Rule::in([EntitlementGrant::COMPLIMENTARY, EntitlementGrant::STAFF_CORRECTION])],
            'value' => ['required', 'integer', 'min:0'],
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['required', 'date_format:Y-m-d'],
            'reason' => ['required', 'string', 'min:10', 'max:500'],
            'request_id' => ['nullable', 'uuid'],
        ]);
        $holder = $data['holder'] === 'organisation' ? Organisation::find($data['organisation_id']) : User::find($data['user_id']);
        if ($holder === null) {
            return $this->refused($data['holder'] === 'organisation' ? 'Organisation not found.' : 'Person not found.');
        }

        return $this->attempt(fn () => response()->json(['data' => $this->presentGrant($this->grants->requestGrant($request->user(), $holder, [
            'feature' => $data['feature'], 'source' => $data['source'], 'value' => (int) $data['value'],
            'starts_at' => Grants::startOf($data['starts_on']), 'ends_at' => Grants::endOf($data['ends_on']), 'reason' => $data['reason'],
        ], isset($data['request_id']) ? EntitlementRequest::findOrFail($data['request_id']) : null))], 201));
    }

    public function decideGrant(Request $request, string $grant, string $decision): JsonResponse
    {
        $data = $request->validate(['note' => ['required', 'string', 'min:10', 'max:500']]);

        return $this->attempt(fn () => response()->json(['data' => $this->presentGrant(
            $this->grants->decideGrant($request->user(), $grant, $decision === 'approve', $data['note']))]));
    }

    public function cancelGrant(Request $request, string $grant): JsonResponse
    {
        return $this->attempt(fn () => response()->json(['data' => $this->presentGrant($this->grants->cancelGrant($request->user(), $grant))]));
    }

    public function revokeGrant(Request $request, string $grant): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:10', 'max:500']]);

        return $this->attempt(fn () => response()->json(['data' => $this->presentGrant($this->grants->revokeGrant($request->user(), $grant, $data['reason']))]));
    }

    public function agreements(Request $request): JsonResponse
    {
        $rows = PartnerAgreement::with('terms.definition')->orderByRaw("status = 'requested' desc")->orderByDesc('created_at')->limit(200)->get();

        return response()->json(['data' => $rows->map(fn (PartnerAgreement $a) => $this->presentAgreement($a))->values()]);
    }

    public function showAgreement(Request $request, string $agreement): JsonResponse
    {
        $row = PartnerAgreement::with('terms.definition')->findOrFail($agreement);
        $grants = EntitlementGrant::with('organisation:id,name')->where('agreement_id', $row->id)->orderByDesc('created_at')->get();

        return response()->json(['data' => $this->presentAgreement($row) + [
            'contact_name' => $row->contact_name, 'contact_email' => $row->contact_email,
            'organisations' => $grants->groupBy('organisation_id')->map(fn (Collection $g) => [
                'id' => $g->first()->organisation_id, 'name' => $g->first()->organisation?->name,
                'added_at' => $g->min('created_at')->toIso8601ZuluString(),
                'current' => $g->contains(fn (EntitlementGrant $x) => $x->revoked_at === null && $x->ends_at->gt(now())),
                'removed_at' => $g->max('revoked_at')?->toIso8601ZuluString(),
                'removed_reason' => $g->sortByDesc('revoked_at')->first()->revoke_reason,
            ])->values(),
        ]]);
    }

    public function storeAgreement(Request $request): JsonResponse
    {
        $data = $request->validate([
            'reference' => ['required', 'string', 'min:2', 'max:60'],
            'partner_name' => ['required', 'string', 'min:2', 'max:120'],
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['required', 'date_format:Y-m-d'],
            'max_organisations' => ['required', 'integer', 'between:1,1000'],
            'contact_name' => ['nullable', 'string', 'max:120'],
            'contact_email' => ['nullable', 'email', 'max:190'],
            'notes' => ['required', 'string', 'min:10', 'max:1000'],
            'terms' => ['required', 'array', 'min:1', 'max:20'],
            'terms.*.feature' => ['required', 'string', 'max:60', 'distinct'],
            'terms.*.value' => ['required', 'integer', 'min:1'],
        ]);

        return $this->attempt(fn () => response()->json(['data' => $this->presentAgreement($this->grants->requestAgreement($request->user(), [
            'reference' => $data['reference'], 'partner_name' => $data['partner_name'],
            'starts_at' => Grants::startOf($data['starts_on']), 'ends_at' => Grants::endOf($data['ends_on']),
            'max_organisations' => (int) $data['max_organisations'], 'contact_name' => $data['contact_name'] ?? null,
            'contact_email' => $data['contact_email'] ?? null, 'notes' => $data['notes'],
            'terms' => collect($data['terms'])->mapWithKeys(fn ($t) => [$t['feature'] => (int) $t['value']])->all(),
        ])->load('terms.definition'))], 201));
    }

    public function decideAgreement(Request $request, string $agreement, string $decision): JsonResponse
    {
        $data = $request->validate(['note' => ['required', 'string', 'min:10', 'max:500']]);

        return $this->attempt(fn () => response()->json(['data' => $this->presentAgreement(
            $this->grants->decideAgreement($request->user(), $agreement, $decision === 'approve', $data['note'])->load('terms.definition'))]));
    }

    public function withdrawAgreement(Request $request, string $agreement): JsonResponse
    {
        return $this->attempt(fn () => response()->json(['data' => $this->presentAgreement(
            $this->grants->withdrawAgreement($request->user(), $agreement)->load('terms.definition'))]));
    }

    public function addOrganisations(Request $request, string $agreement): JsonResponse
    {
        $data = $request->validate([
            'organisation_ids' => ['required', 'array', 'min:1', 'max:100'],
            'organisation_ids.*' => ['required', 'uuid', 'distinct'],
            'reason' => ['required', 'string', 'min:10', 'max:500'],
            'request_id' => ['nullable', 'uuid'],
        ]);

        return $this->attempt(fn () => response()->json(['data' => [
            'added' => count($this->grants->addOrganisations($request->user(), $agreement, $data['organisation_ids'], $data['reason'],
                isset($data['request_id']) ? EntitlementRequest::findOrFail($data['request_id']) : null)),
        ]], 201));
    }

    public function removeOrganisation(Request $request, string $agreement, string $organisation): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:10', 'max:500']]);

        return $this->attempt(fn () => response()->json(['data' => [
            'revoked' => $this->grants->removeOrganisation($request->user(), $agreement, $organisation, $data['reason']),
        ]]));
    }

    public function requestCancellation(Request $request, string $agreement): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:10', 'max:500']]);

        return $this->attempt(fn () => response()->json(['data' => $this->presentAgreement(
            $this->grants->requestCancellation($request->user(), $agreement, $data['reason'])->load('terms.definition'))]));
    }

    /** Confirming needs finance.approve and someone other than the person who asked; turning down, either. */
    public function decideCancellation(Request $request, string $agreement, string $decision): JsonResponse
    {
        abort_if($decision === 'confirm' && ! $request->user()->can('finance.approve'), 403);

        return $this->attempt(fn () => response()->json(['data' => $this->presentAgreement(
            $this->grants->decideCancellation($request->user(), $agreement, $decision === 'confirm')->load('terms.definition'))]));
    }

    public function requests(Request $request): JsonResponse
    {
        $data = $request->validate(['status' => ['nullable', Rule::in(['open', 'granted', 'declined', 'withdrawn'])]]);
        $rows = EntitlementRequest::with(['definition', 'organisation:id,name', 'grant'])
            ->when($data['status'] ?? null, fn ($w, $s) => $w->where('status', $s))
            ->orderByRaw("status = 'open' desc")->orderByDesc('created_at')->limit(200)->get();
        $proposed = EntitlementGrant::whereIn('request_id', $rows->pluck('id'))->where('status', EntitlementGrant::REQUESTED)->pluck('id', 'request_id');

        return response()->json(['data' => $rows->map(fn (EntitlementRequest $r) => $this->presentRequest($r) + [
            'organisation' => ['id' => $r->organisation_id, 'name' => $r->organisation?->name],
            'current' => $r->organisation === null ? null : $this->entitlements->explain($r->organisation, $r->feature),
            'grant_proposed' => $proposed->get($r->id),
        ])->values()]);
    }

    public function declineRequest(Request $request, string $entitlementRequest): JsonResponse
    {
        $data = $request->validate(['message' => ['required', 'string', 'min:10', 'max:500']]);

        return $this->attempt(fn () => response()->json(['data' => $this->presentRequest(
            $this->requests->decline($request->user(), $entitlementRequest, $data['message']))]));
    }

    /** Organisations to choose from (name search), with what they hold now for the pilot feature. */
    public function organisations(Request $request): JsonResponse
    {
        $data = $request->validate(['q' => ['required', 'string', 'min:2', 'max:120']]);
        $q = '%'.addcslashes(trim($data['q']), '%_\\').'%';

        return response()->json(['data' => Organisation::where('name', 'ilike', $q)->orderBy('name')->limit(20)->get(['id', 'name', 'verification_status', 'suspended_at'])
            ->map(fn (Organisation $o) => [
                'id' => $o->id, 'name' => $o->name, 'verification_status' => $o->verification_status, 'suspended' => $o->isSuspended(),
                'invitations' => $this->entitlements->limit($o, TalentInvitation::FEATURE),
            ])->values()]);
    }

    public function report(Request $request, UsageReport $report): JsonResponse|Response
    {
        $data = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'format' => ['nullable', Rule::in(['json', 'csv'])],
        ]);
        $to = isset($data['to']) ? Grants::endOf($data['to']) : now();
        $from = isset($data['from']) ? Grants::startOf($data['from']) : $to->copy()->subDays(UsageReport::DEFAULT_DAYS);
        if ($to->lte($from) || $from->diffInDays($to) > UsageReport::MAX_DAYS) {
            return $this->refused('Choose a period of one day to one year, ending after it starts.');
        }
        $built = $report->build($from, $to);
        if (($data['format'] ?? 'json') === 'csv') {
            return response($report->csv($built), 200, [
                'Content-Type' => 'text/csv; charset=UTF-8',
                'Content-Disposition' => 'attachment; filename="ytp-allowances-'.$from->copy()->setTimezone('Africa/Lusaka')->format('Y-m-d').'.csv"',
                'Cache-Control' => 'no-store',
            ]);
        }

        return response()->json(['data' => $built]);
    }

    // ----- Presentation ------------------------------------------------------------------------------

    /** @return array<string, mixed> */
    private function presentGrant(EntitlementGrant $g): array
    {
        $g->loadMissing(['definition', 'agreement', 'organisation:id,name']);
        $people = self::names([$g->requested_by, $g->decided_by, $g->revoked_by, $g->user_id]);

        return [
            'id' => $g->id, 'feature' => $g->feature, 'feature_name' => $g->definition?->name, 'unit' => $g->definition?->unit,
            'period' => $g->definition?->period, 'source' => $g->source, 'value' => $g->value, 'status' => $g->status,
            'state' => self::state($g),
            'holder' => $g->organisation_id !== null
                ? ['kind' => 'organisation', 'id' => $g->organisation_id, 'name' => $g->organisation?->name]
                : ['kind' => 'person', 'id' => $g->user_id, 'name' => $people->get($g->user_id)],
            'starts_at' => $g->starts_at->toIso8601ZuluString(), 'ends_at' => $g->ends_at->toIso8601ZuluString(),
            'reason' => $g->reason,
            'agreement' => $g->agreement === null ? null : ['id' => $g->agreement->id, 'reference' => $g->agreement->reference, 'partner_name' => $g->agreement->partner_name],
            'request_id' => $g->request_id,
            'requested_by' => $people->get($g->requested_by), 'requested_by_id' => $g->requested_by,
            'decided_by' => $people->get($g->decided_by), 'decided_at' => $g->decided_at?->toIso8601ZuluString(), 'decision_note' => $g->decision_note,
            'revoked_at' => $g->revoked_at?->toIso8601ZuluString(), 'revoked_by' => $people->get($g->revoked_by), 'revoke_reason' => $g->revoke_reason,
            'created_at' => $g->created_at->toIso8601ZuluString(),
        ];
    }

    /** @return array<string, mixed> */
    private function presentAgreement(PartnerAgreement $a): array
    {
        $people = self::names([$a->requested_by, $a->decided_by, $a->cancel_requested_by, $a->cancelled_by]);

        return [
            'id' => $a->id, 'reference' => $a->reference, 'partner_name' => $a->partner_name, 'status' => $a->status,
            'running' => $a->isRunning(), 'ended' => $a->ends_at->lte(now()),
            'starts_at' => $a->starts_at->toIso8601ZuluString(), 'ends_at' => $a->ends_at->toIso8601ZuluString(),
            'max_organisations' => $a->max_organisations,
            'organisations_covered' => EntitlementGrant::where('agreement_id', $a->id)->whereNull('revoked_at')->where('ends_at', '>', now())->distinct()->count('organisation_id'),
            'notes' => $a->notes,
            'terms' => $a->terms->map(fn ($t) => ['feature' => $t->feature, 'name' => $t->definition?->name, 'unit' => $t->definition?->unit,
                'period' => $t->definition?->period, 'value' => $t->value])->values(),
            'requested_by' => $people->get($a->requested_by), 'requested_by_id' => $a->requested_by,
            'decided_by' => $people->get($a->decided_by), 'decided_at' => $a->decided_at?->toIso8601ZuluString(), 'decision_note' => $a->decision_note,
            'cancellation' => $a->cancel_requested_at === null && $a->cancelled_at === null ? null : [
                'requested_by' => $people->get($a->cancel_requested_by), 'requested_by_id' => $a->cancel_requested_by,
                'requested_at' => $a->cancel_requested_at?->toIso8601ZuluString(), 'reason' => $a->cancel_reason,
                'cancelled_by' => $people->get($a->cancelled_by), 'cancelled_at' => $a->cancelled_at?->toIso8601ZuluString(),
            ],
            'created_at' => $a->created_at->toIso8601ZuluString(),
        ];
    }

    /** @return array<string, mixed> */
    public static function presentRequest(EntitlementRequest $r): array
    {
        $r->loadMissing(['definition', 'grant']);
        $people = self::names([$r->asked_by]);

        return [
            'id' => $r->id, 'feature' => $r->feature, 'feature_name' => $r->definition?->name, 'unit' => $r->definition?->unit,
            'status' => $r->status, 'reason' => $r->reason, 'value_asked' => $r->value_asked,
            'asked_by' => $people->get($r->asked_by), 'asked_by_id' => $r->asked_by,
            'message' => $r->message, 'decided_at' => $r->decided_at?->toIso8601ZuluString(),
            'grant' => $r->grant === null ? null : Entitlements::grantSummary($r->grant),
            'created_at' => $r->created_at->toIso8601ZuluString(),
        ];
    }

    private static function state(EntitlementGrant $g): string
    {
        return match (true) {
            $g->status !== EntitlementGrant::APPROVED => $g->status,
            $g->revoked_at !== null => 'revoked',
            $g->ends_at->lte(now()) => 'ended',
            $g->starts_at->gt(now()) => 'not_started',
            default => 'current',
        };
    }

    /** @param list<?string> $ids @return Collection<string, string> */
    private static function names(array $ids): Collection
    {
        return User::whereIn('id', array_values(array_filter($ids)))->get(['id', 'first_name', 'last_name'])
            ->mapWithKeys(fn (User $u) => [$u->id => trim($u->first_name.' '.$u->last_name)]);
    }

    private function attempt(callable $action): JsonResponse
    {
        try {
            return $action();
        } catch (EntitlementRefused $e) {
            return $this->refused($e->getMessage());
        }
    }

    private function refused(string $message): JsonResponse
    {
        return response()->json(['message' => $message], 422);
    }
}
