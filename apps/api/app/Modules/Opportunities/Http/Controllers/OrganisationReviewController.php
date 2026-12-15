<?php

namespace App\Modules\Opportunities\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Opportunities\Http\Resources\OrganisationResource;
use App\Modules\Opportunities\Models\Organisation;
use App\Modules\Opportunities\Models\OrganisationEvidence;
use App\Modules\Opportunities\Models\OrganisationMember;
use App\Modules\Opportunities\Models\OrganisationVerificationEvent;
use App\Modules\Opportunities\Models\OrganisationVerificationRequest;
use App\Modules\Opportunities\Services\Verifications;
use App\Modules\Talent\Http\Requests\SaveTalentProfileRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/**
 * The organisation verification queue for staff holding `organisations.verify` (M3.2, D-104):
 * YTP Staff, YTP Administrator and Super Administrator. It shows organisations, their owners and
 * their evidence only; it gives no access to the talent registry or to young people's documents.
 */
class OrganisationReviewController extends Controller
{
    public function __construct(private readonly Verifications $verifications) {}

    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'status' => ['nullable', Rule::in(Organisation::STATUSES)],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);
        $status = $filters['status'] ?? Organisation::PENDING;

        $page = Organisation::where('verification_status', $status)
            ->withCount(['members as owners_count' => fn ($q) => $q->where('role', OrganisationMember::OWNER)])
            ->addSelect(['submitted_at' => OrganisationVerificationRequest::select('created_at')
                ->whereColumn('organisation_id', 'organisations.id')->latest('created_at')->limit(1)])
            // Oldest submission first for the waiting list; most recent change first otherwise.
            ->when($status === Organisation::PENDING, fn ($q) => $q->orderBy('submitted_at'), fn ($q) => $q->orderByDesc('updated_at'))
            ->orderBy('id')
            ->paginate(25)->withQueryString();

        return response()->json([
            'data' => collect($page->items())->map(fn (Organisation $o) => [
                'id' => $o->id,
                'name' => $o->name,
                'type' => $o->type,
                'verification_status' => $o->verification_status,
                'submitted_at' => $o->submitted_at ? Carbon::parse($o->submitted_at)->toIso8601ZuluString() : null,
                'owners_count' => $o->owners_count,
            ])->all(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    public function show(Request $request, string $organisation): JsonResponse
    {
        $model = Organisation::with(['industry', 'province', 'logo'])->find($organisation);
        abort_if($model === null, 404);
        $members = OrganisationMember::with('user')->where('organisation_id', $model->id)->orderBy('joined_at')->orderBy('id')->get();
        $request_ = OrganisationVerificationRequest::with(['submitter', 'reviewer'])->where('organisation_id', $model->id)
            ->latest('created_at')->latest('id')->first();

        // The evidence the reviewer decides on: what was submitted, or (with no request yet) what is uploaded.
        $current = OrganisationEvidence::with('document')->where('organisation_id', $model->id)->get()->keyBy('id');
        $items = $request_ !== null
            ? collect($request_->evidence)->map(fn (array $e) => [$e['evidence_id'], $e['kind']])
            : $current->map(fn (OrganisationEvidence $e) => [$e->id, $e->kind])->values();

        $profile = (new OrganisationResource($model))->resolve($request);
        unset($profile['my_role']);

        return response()->json(['data' => [
            'organisation' => $profile,
            'owners' => $members->where('role', OrganisationMember::OWNER)->map(fn (OrganisationMember $m) => [
                'name' => $m->user->full_name, 'email' => $m->user->email, 'joined_at' => $m->joined_at->toIso8601ZuluString(),
            ])->values()->all(),
            'members_count' => $members->count(),
            'is_member' => $members->contains('user_id', $request->user()->id),
            'checklist' => collect(OrganisationEvidence::REQUIRED[$model->type] ?? [])->map(fn (string $k) => ['kind' => $k, 'label' => OrganisationEvidence::KINDS[$k]])->all(),
            'request' => $request_ ? [
                'id' => $request_->id,
                'status' => $request_->status,
                'representative_name' => $request_->representative_name,
                'representative_position' => $request_->representative_position,
                'declaration' => $request_->declaration_version === OrganisationVerificationRequest::DECLARATION_VERSION ? OrganisationVerificationRequest::DECLARATION : null,
                'submitted_by' => $request_->submitter ? ['name' => $request_->submitter->full_name, 'email' => $request_->submitter->email] : null,
                'submitted_at' => $request_->created_at->toIso8601ZuluString(),
                'decided_at' => $request_->decided_at?->toIso8601ZuluString(),
                'decision_reason' => $request_->decision_reason,
                'reviewer' => $request_->reviewer?->email,
            ] : null,
            'evidence' => $items->map(function (array $item) use ($current) {
                [$id, $kind] = $item;
                $row = $current->get($id);

                return [
                    'id' => $id,
                    'kind' => $kind,
                    'kind_label' => OrganisationEvidence::KINDS[$kind] ?? $kind,
                    'name' => $row?->document->original_name,
                    'status' => $row ? VerificationController::fileStatus($row->document) : 'removed',
                ];
            })->values()->all(),
            'history' => OrganisationVerificationEvent::with('actor')->where('organisation_id', $model->id)
                ->orderByDesc('created_at')->orderByDesc('id')->limit(100)->get()
                ->map(fn (OrganisationVerificationEvent $e) => [
                    'from' => $e->from_status,
                    'to' => $e->to_status,
                    'at' => $e->created_at->toIso8601ZuluString(),
                    'reason' => $e->reason,
                    'actor' => $e->actor?->email ?? ($e->actor_id === null && $e->to_status === Organisation::EXPIRED ? 'System' : null),
                ])->all(),
        ]]);
    }

    /** A signed link to one evidence file; recorded as `organisation.evidence_viewed`. */
    public function evidence(Request $request, string $organisation, string $evidence): JsonResponse
    {
        $model = OrganisationEvidence::with(['document', 'organisation'])->where('organisation_id', $organisation)->whereKey($evidence)->first();
        abort_if($model === null, 404, 'This file is not available.');

        return response()->json(['data' => $this->verifications->evidenceLink($request->user(), $model, true)]);
    }

    public function decide(Request $request, string $organisation): JsonResponse
    {
        if (is_string($request->input('reason'))) {
            $request->merge(['reason' => SaveTalentProfileRequest::plainText($request->input('reason'))]);
        }
        $data = $request->validate([
            'request_id' => ['required', 'uuid'],
            'decision' => ['required', Rule::in(OrganisationVerificationRequest::DECISIONS)],
            'reason' => ['required', 'string', 'min:3', 'max:1000'],
        ], ['reason.required' => 'Give the reason for this decision. It is kept in the history; for changes or a rejection the organisation sees it.']);
        $this->verifications->decide($request->user(), $organisation, $data['request_id'], $data['decision'], $data['reason']);

        return $this->show($request, $organisation);
    }
}
