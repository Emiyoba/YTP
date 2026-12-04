<?php

namespace App\Modules\Opportunities\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Opportunities\Models\OpportunityAppeal;
use App\Modules\Opportunities\Models\OpportunityModerationAction;
use App\Modules\Opportunities\Models\OpportunityReport;
use App\Modules\Opportunities\Models\Organisation;
use App\Modules\Opportunities\Models\Posting;
use App\Modules\Opportunities\Services\Discovery;
use App\Modules\Opportunities\Services\Moderation;
use App\Modules\Opportunities\Services\Organisations;
use App\Modules\Talent\Http\Requests\SaveTalentProfileRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Reporting and moderation of opportunities (M3.6, D-110):
 *  - any signed-in person reports a public posting or a verified organisation;
 *  - holders of `opportunities.moderate` work the queue, act with a reason, and decide appeals
 *    (never their own actions);
 *  - an organisation's members see the actions taken on it, with reasons; owners ask for a review.
 * Reporters are never shown to organisations.
 */
class ModerationController extends Controller
{
    public function __construct(
        private readonly Moderation $moderation,
        private readonly Discovery $discovery,
        private readonly Organisations $organisations,
    ) {}

    // ---- Reporting -------------------------------------------------------------------------

    public function report(Request $request): JsonResponse
    {
        if (is_string($request->input('details'))) {
            $request->merge(['details' => SaveTalentProfileRequest::plainText($request->input('details'))]);
        }
        $data = $request->validate([
            'posting_id' => ['nullable', 'uuid', 'required_without:organisation_id'],
            'organisation_id' => ['nullable', 'uuid', 'required_without:posting_id'],
            'reason' => ['required', Rule::in(OpportunityReport::PERSON_REASONS)],
            'details' => ['nullable', 'string', 'max:1000', 'required_if:reason,other'],
        ], ['details.required_if' => 'Tell us what is wrong.']);

        if (! empty($data['posting_id'])) {
            $posting = $this->discovery->visible()->with('organisation')->whereKey($data['posting_id'])->first();
            abort_if($posting === null, 404, 'This opportunity is not available.');
            $organisation = $posting->organisation;
        } else {
            $posting = null;
            $organisation = Organisation::find($data['organisation_id']);
            abort_if($organisation === null || ! $organisation->isVerified() || $organisation->isSuspended(), 404, 'This organisation is not available.');
        }
        $this->moderation->report($request->user(), $posting, $organisation, $data['reason'], $data['details'] ?? null);

        return response()->json(['data' => ['message' => 'Thank you. The YTP team will look at your report. The organisation is not told who reported it.']], 201);
    }

    // ---- The staff queue --------------------------------------------------------------------

    /** Open reports, one row per target (a posting, or an organisation as a whole). */
    public function queue(Request $request): JsonResponse
    {
        $data = $request->validate(['status' => ['nullable', Rule::in(['open', 'actioned', 'dismissed'])]]);
        $status = $data['status'] ?? 'open';
        $rows = OpportunityReport::query()
            ->select('organisation_id', 'posting_id', DB::raw('count(*) as reports'), DB::raw('bool_or(automatic) as automatic'),
                DB::raw("string_agg(DISTINCT reason, ',') as reasons"), DB::raw('max(created_at) as latest'))
            ->where('status', $status)->groupBy('organisation_id', 'posting_id')->orderByDesc(DB::raw('max(created_at)'))->limit(200)->get();
        $organisations = Organisation::whereIn('id', $rows->pluck('organisation_id'))->get()->keyBy('id');
        $postings = Posting::whereIn('id', $rows->pluck('posting_id')->filter())->get()->keyBy('id');

        return response()->json(['data' => $rows->map(fn ($r) => [
            'organisation' => ['id' => $r->organisation_id, 'name' => $organisations[$r->organisation_id]?->name, 'suspended' => (bool) $organisations[$r->organisation_id]?->isSuspended()],
            'posting' => $r->posting_id ? ['id' => $r->posting_id, 'title' => $postings[$r->posting_id]?->title, 'moderation_status' => $postings[$r->posting_id]?->moderation_status] : null,
            'reports' => (int) $r->reports,
            'automatic' => (bool) $r->automatic,
            'reasons' => explode(',', (string) $r->reasons),
            'latest' => Carbon::parse($r->latest)->toIso8601ZuluString(),
        ])->all()]);
    }

    /** One target: what it is, its reports (never who made them), the actions and appeals. */
    public function target(Request $request): JsonResponse
    {
        $data = $request->validate(['organisation_id' => ['required', 'uuid'], 'posting_id' => ['nullable', 'uuid']]);
        $organisation = Organisation::find($data['organisation_id']);
        abort_if($organisation === null, 404);
        $posting = ! empty($data['posting_id']) ? Posting::with(['province', 'skills.skill', 'revisions'])->where('organisation_id', $organisation->id)->whereKey($data['posting_id'])->first() : null;
        abort_if(! empty($data['posting_id']) && $posting === null, 404);

        $reports = OpportunityReport::with('invitation.posting:id,title')->where('organisation_id', $organisation->id)
            ->when($posting, fn ($q) => $q->where('posting_id', $posting->id), fn ($q) => $q->whereNull('posting_id'))
            ->latest('created_at')->orderByDesc('id')->limit(100)->get();
        $actions = OpportunityModerationAction::with(['moderator', 'appeal.decider', 'posting'])->where('organisation_id', $organisation->id)
            ->when($posting, fn ($q) => $q->where('posting_id', $posting->id))
            ->latest('created_at')->orderByDesc('id')->limit(100)->get();

        return response()->json(['data' => [
            'organisation' => [
                'id' => $organisation->id, 'name' => $organisation->name, 'verified' => $organisation->isVerified(),
                'suspended' => $organisation->isSuspended(), 'suspended_at' => $organisation->suspended_at?->toIso8601ZuluString(),
            ],
            'posting' => $posting ? [
                'id' => $posting->id, 'title' => $posting->title, 'type' => $posting->type, 'status' => $posting->effectiveStatus(),
                'moderation_status' => $posting->moderation_status, 'description' => $posting->description,
                'responsibilities' => $posting->responsibilities, 'requirements' => $posting->requirements,
                'is_paid' => $posting->is_paid, 'pay_min' => $posting->pay_min, 'pay_max' => $posting->pay_max, 'pay_period' => $posting->pay_period,
            ] : null,
            'reports' => $reports->map(fn (OpportunityReport $r) => [
                'id' => $r->id, 'reason' => $r->reason, 'reason_label' => OpportunityReport::REASONS[$r->reason], 'details' => $r->details,
                'automatic' => $r->automatic, 'status' => $r->status, 'at' => $r->created_at->toIso8601ZuluString(),
                // M3.7: a reported invitation (what the organisation sent; never who received it).
                'invitation' => $r->invitation ? [
                    'posting_title' => $r->invitation->posting?->title, 'message' => $r->invitation->message,
                    'sent_at' => $r->invitation->created_at->toIso8601ZuluString(),
                ] : null,
            ])->all(),
            'actions' => $actions->map(fn (OpportunityModerationAction $a) => $this->presentAction($a, true))->all(),
            'available' => $this->availableActions($organisation, $posting),
        ]]);
    }

    public function act(Request $request): JsonResponse
    {
        $data = $this->reasoned($request, [
            'organisation_id' => ['required', 'uuid'],
            'posting_id' => ['nullable', 'uuid'],
            'action' => ['required', Rule::in(array_keys(OpportunityModerationAction::LABELS))],
        ]);
        $organisation = Organisation::find($data['organisation_id']);
        abort_if($organisation === null, 404);
        $posting = ! empty($data['posting_id']) ? Posting::where('organisation_id', $organisation->id)->whereKey($data['posting_id'])->first() : null;
        abort_if(! empty($data['posting_id']) && $posting === null, 404);
        if (in_array($data['action'], ['hide_posting', 'remove_posting', 'restore_posting'], true) && $posting === null) {
            abort(422, 'Choose the posting.');
        }
        $action = $this->moderation->act($request->user(), $organisation, in_array($data['action'], ['suspend_organisation', 'lift_suspension'], true) ? null : $posting, $data['action'], $data['reason']);

        return response()->json(['data' => $this->presentAction($action->fresh(['moderator']), true)], 201);
    }

    public function dismiss(Request $request): JsonResponse
    {
        $data = $request->validate(['organisation_id' => ['required', 'uuid'], 'posting_id' => ['nullable', 'uuid']]);
        $organisation = Organisation::find($data['organisation_id']);
        abort_if($organisation === null, 404);
        $posting = ! empty($data['posting_id']) ? Posting::where('organisation_id', $organisation->id)->whereKey($data['posting_id'])->first() : null;

        return response()->json(['data' => ['dismissed' => $this->moderation->dismiss($request->user(), $organisation, $posting)]]);
    }

    public function appeals(Request $request): JsonResponse
    {
        $data = $request->validate(['status' => ['nullable', Rule::in(['pending', 'upheld', 'overturned'])]]);
        $rows = OpportunityAppeal::with(['action.posting', 'action.moderator', 'decider'])->where('status', $data['status'] ?? 'pending')
            ->orderBy('created_at')->limit(200)->get();
        $organisations = Organisation::whereIn('id', $rows->pluck('organisation_id'))->pluck('name', 'id');

        return response()->json(['data' => $rows->map(fn (OpportunityAppeal $a) => [
            'id' => $a->id,
            'organisation' => ['id' => $a->organisation_id, 'name' => $organisations[$a->organisation_id] ?? null],
            'action' => $this->presentAction($a->action, true),
            'message' => $a->message,
            'status' => $a->status,
            'mine' => $a->action->moderator_id === $request->user()->id,
            'decided_by' => $a->decider?->email,
            'decision_reason' => $a->decision_reason,
            'at' => $a->created_at->toIso8601ZuluString(),
        ])->all()]);
    }

    public function decideAppeal(Request $request, string $appeal): JsonResponse
    {
        $model = OpportunityAppeal::find($appeal);
        abort_if($model === null, 404);
        $data = $this->reasoned($request, ['decision' => ['required', Rule::in(['upheld', 'overturned'])]]);
        $decided = $this->moderation->decideAppeal($request->user(), $model, $data['decision'], $data['reason']);

        return response()->json(['data' => ['id' => $decided->id, 'status' => $decided->status]]);
    }

    // ---- The organisation's view ------------------------------------------------------------

    /** Actions on the organisation and its postings, with reasons; never reports or reporters. */
    public function notices(Request $request, string $organisation): JsonResponse
    {
        $member = $this->organisations->membership($request->user(), $organisation);
        $actions = OpportunityModerationAction::with(['appeal', 'posting', 'reversal'])->where('organisation_id', $organisation)->latest('created_at')->orderByDesc('id')->limit(100)->get();

        return response()->json([
            'data' => $actions->map(fn (OpportunityModerationAction $a) => $this->presentAction($a, false) + [
                'can_appeal' => $member->isOwner() && in_array($a->action, OpportunityModerationAction::RESTRICTING, true) && $a->appeal === null && $a->reversal === null,
            ])->all(),
            'suspended' => $member->organisation->isSuspended(),
        ]);
    }

    public function appeal(Request $request, string $organisation, string $moderationAction): JsonResponse
    {
        $member = $this->organisations->ownership($request->user(), $organisation);
        $model = OpportunityModerationAction::where('organisation_id', $member->organisation_id)->whereKey($moderationAction)->first();
        abort_if($model === null, 404);
        if (is_string($request->input('message'))) {
            $request->merge(['message' => SaveTalentProfileRequest::plainText($request->input('message'))]);
        }
        $data = $request->validate(['message' => ['required', 'string', 'min:3', 'max:2000']]);
        $appeal = $this->moderation->appeal($request->user(), $model, $data['message']);

        return response()->json(['data' => ['id' => $appeal->id, 'status' => $appeal->status]], 201);
    }

    /** @return array<string, mixed> */
    private function presentAction(OpportunityModerationAction $a, bool $staff): array
    {
        $a->loadMissing(['appeal', 'posting', 'reversal']);

        return [
            'id' => $a->id,
            'action' => $a->action,
            'label' => OpportunityModerationAction::LABELS[$a->action],
            'reason' => $a->reason,
            'posting' => $a->posting ? ['id' => $a->posting->id, 'title' => $a->posting->title] : null,
            'at' => $a->created_at->toIso8601ZuluString(),
            'reversed' => $a->reversal !== null,
            'appeal' => $a->appeal ? ['status' => $a->appeal->status, 'decision_reason' => $a->appeal->decision_reason] : null,
            // Staff see who acted; organisations see "YTP".
            'moderator' => $staff ? $a->moderator?->email : null,
        ];
    }

    /** @return list<string> */
    private function availableActions(Organisation $organisation, ?Posting $posting): array
    {
        $actions = [];
        if ($posting !== null) {
            $actions = match ($posting->moderation_status) {
                Posting::VISIBLE => ['hide_posting', 'remove_posting'],
                Posting::HIDDEN => ['restore_posting', 'remove_posting'],
                default => [],
            };
        }
        $actions[] = $organisation->isSuspended() ? 'lift_suspension' : 'suspend_organisation';

        return $actions;
    }

    /** @param array<string, mixed> $rules @return array<string, mixed> */
    private function reasoned(Request $request, array $rules): array
    {
        if (is_string($request->input('reason'))) {
            $request->merge(['reason' => SaveTalentProfileRequest::plainText($request->input('reason'))]);
        }

        return $request->validate($rules + ['reason' => ['required', 'string', 'min:3', 'max:2000']], [
            'reason.required' => 'Give the reason. The organisation sees it and can ask for a review.',
        ]);
    }
}
