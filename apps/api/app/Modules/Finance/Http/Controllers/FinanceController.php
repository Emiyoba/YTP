<?php

namespace App\Modules\Finance\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Audit\AuditLogger;
use App\Modules\Credits\Models\CreditAccount;
use App\Modules\Credits\Models\CreditEntry;
use App\Modules\Finance\Models\CreditPriceRequest;
use App\Modules\Finance\Models\CreditRequest;
use App\Modules\Finance\Services\CreditRequests;
use App\Modules\Finance\Services\FinanceRefused;
use App\Modules\Payments\Http\Controllers\PaymentController;
use App\Modules\Payments\Models\Payment;
use App\Modules\Payments\Models\PaymentRefund;
use App\Modules\Payments\Services\PaymentRefunds;
use App\Modules\Payments\Services\RefundRefused;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

/**
 * Finance administration (M4.5, D-121; F5, F7, F14). Staff search payments, see a payment's
 * history, a person's credits and the open requests; request refunds, awards and adjustments; and
 * decide requests made by someone else. Provider payloads are never stored, so never shown.
 */
class FinanceController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function payments(Request $request): JsonResponse
    {
        $data = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', Rule::in(['pending', 'succeeded', 'failed', 'cancelled', 'expired'])],
            'flagged' => ['nullable', 'boolean'],
        ]);
        $query = Payment::query()->with('user:id,first_name,last_name,email')->latest();
        if ($q = trim((string) ($data['q'] ?? ''))) {
            $query->where(fn ($w) => $w->where('reference', strtoupper($q))
                ->orWhereHas('user', fn ($u) => $u->where('email', strtolower($q))
                    ->orWhereRaw("lower(first_name || ' ' || last_name) LIKE ?", ['%'.addcslashes(mb_strtolower($q), '%_\\').'%'])));
        }
        if (isset($data['status'])) {
            $query->where('status', $data['status']);
        }
        if ($request->boolean('flagged')) {
            $query->whereNotNull('flagged_at');
        }
        $page = $query->paginate(25);

        return response()->json([
            'data' => $page->getCollection()->map(fn (Payment $p) => $this->present($p))->values(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    private function present(Payment $p, bool $full = false): array
    {
        $row = PaymentController::summary($p) + [
            'person' => $p->user === null ? null : ['id' => $p->user->id, 'name' => trim($p->user->first_name.' '.$p->user->last_name), 'email' => $p->user->email],
            'provider' => $p->provider,
            'provider_reference' => $p->provider_reference,
            'error_code' => $p->error_code,
            'flag_reason' => $p->flag_reason,
            'flagged_at' => $p->flagged_at?->toIso8601String(),
        ];
        if ($full) {
            $staff = $this->names($p->events()->pluck('actor_id'));
            $row['events'] = $p->events()->orderBy('created_at')->get()->map(fn ($e) => [
                'type' => $e->type, 'to_status' => $e->to_status, 'data' => $e->data, 'by' => $staff->get($e->actor_id), 'at' => $e->created_at->toIso8601String(),
            ])->values();
            $row['refunds'] = PaymentRefund::where('payment_id', $p->id)->orderBy('created_at')->get()->map(fn ($r) => $this->refund($r))->values();
        }

        return $row;
    }

    public function showPayment(string $payment): JsonResponse
    {
        return response()->json(['data' => $this->present(Payment::with('user')->findOrFail($payment), true)]);
    }

    public function credits(string $user): JsonResponse
    {
        $person = User::findOrFail($user);
        $account = CreditAccount::where('user_id', $person->id)->first();
        $entries = $account === null ? null : CreditEntry::with('journal')->where('account_id', $account->id)->latest('created_at')->paginate(25);

        return response()->json(['data' => [
            'person' => ['id' => $person->id, 'name' => trim($person->first_name.' '.$person->last_name), 'email' => $person->email],
            'balance' => $account?->balance ?? 0,
            'history' => $entries === null ? [] : $entries->getCollection()->map(fn (CreditEntry $e) => [
                'journal_id' => $e->journal_id, 'type' => $e->journal->type, 'reason' => $e->journal->reason, 'amount' => $e->amount,
                'balance_after' => $e->balance_after, 'at' => $e->created_at->toIso8601String(),
            ])->values(),
            'requests' => CreditRequest::where('user_id', $person->id)->latest()->limit(20)->get()->map(fn ($r) => $this->creditRequest($r))->values(),
        ]]);
    }

    public function requestRefund(Request $request, PaymentRefunds $refunds, string $payment): JsonResponse
    {
        $data = $request->validate([
            'reason' => ['required', Rule::in(PaymentRefund::ERROR_REASONS)],
            'note' => ['required', 'string', 'min:10', 'max:500'],
        ]);
        $p = Payment::findOrFail($payment);
        try {
            $refund = $refunds->request($p, $data['reason'], trim($data['note']), $request->user());
        } catch (RefundRefused $e) {
            return $this->refused($e->getMessage());
        }
        $this->audit->record('finance.refund_requested', $request->user(), $refund, metadata: ['payment_reference' => $p->reference, 'reason' => $data['reason'], 'amount' => $refund->amount, 'currency' => $refund->currency]);

        return response()->json(['data' => $this->refund($refund)], 201);
    }

    public function recordReversal(Request $request, PaymentRefunds $refunds, string $payment): JsonResponse
    {
        $data = $request->validate(['note' => ['required', 'string', 'min:10', 'max:500']]);
        $p = Payment::findOrFail($payment);
        try {
            $refund = $refunds->recordProviderReversal($p, trim($data['note']), $request->user());
        } catch (RefundRefused $e) {
            return $this->refused($e->getMessage());
        }
        $this->audit->record('finance.provider_reversal_recorded', $request->user(), $refund, metadata: ['payment_reference' => $p->reference, 'credits_reversed' => $refund->credits_reversed, 'credits_shortfall' => $refund->credits_shortfall]);

        return response()->json(['data' => $this->refund($refund)], 201);
    }

    public function decideRefund(Request $request, PaymentRefunds $refunds, string $refund, string $decision): JsonResponse
    {
        $data = $request->validate(['note' => ['required', 'string', 'min:10', 'max:500']]);
        $row = PaymentRefund::findOrFail($refund);
        try {
            $row = $refunds->decide($row, $request->user(), $decision === 'approve', trim($data['note']));
        } catch (RefundRefused $e) {
            return $this->refused($e->getMessage());
        }
        $this->audit->record($decision === 'approve' ? 'finance.refund_approved' : 'finance.refund_rejected', $request->user(), $row, metadata: ['status' => $row->status, 'credits_reversed' => $row->credits_reversed, 'credits_shortfall' => $row->credits_shortfall]);

        return response()->json(['data' => $this->refund($row)]);
    }

    /**
     * Award and adjustment requests need credits.award or credits.adjust (which one depends on the kind).
     * Checked before anything is validated, so people without either learn nothing, not even whether
     * an account exists (M4.7, D-123).
     */
    private function mayRequestCredits(Request $request): void
    {
        abort_unless($request->user()->can('credits.award') || $request->user()->can('credits.adjust'), 403);
    }

    public function requestCredits(Request $request, CreditRequests $requests): JsonResponse
    {
        $this->mayRequestCredits($request);
        $data = $request->validate([
            'kind' => ['required', Rule::in([CreditRequest::AWARD, CreditRequest::ADJUSTMENT])],
            'user_id' => ['required', 'uuid', 'exists:users,id'],
            'credits' => ['required', 'integer', 'between:-100000,100000', 'not_in:0'],
            'note' => ['required', 'string', 'min:10', 'max:500'],
            'related_reference' => ['nullable', 'string', 'max:60'],
        ]);
        $permission = $data['kind'] === CreditRequest::AWARD ? 'credits.award' : 'credits.adjust';
        abort_unless($request->user()->can($permission), 403);
        try {
            $created = $requests->request($request->user(), User::findOrFail($data['user_id']), $data['kind'], (int) $data['credits'], trim($data['note']), $data['related_reference'] ?? null);
        } catch (FinanceRefused $e) {
            return $this->refused($e->getMessage());
        }

        return response()->json(['data' => $this->creditRequest($created)], 201);
    }

    public function decideCredits(Request $request, CreditRequests $requests, string $creditRequest, string $decision): JsonResponse
    {
        $data = $request->validate(['note' => ['required', 'string', 'min:10', 'max:500']]);
        try {
            $row = $requests->decide($request->user(), $creditRequest, $decision === 'approve', trim($data['note']));
        } catch (FinanceRefused $e) {
            return $this->refused($e->getMessage());
        }

        return response()->json(['data' => $this->creditRequest($row)]);
    }

    public function cancelCredits(Request $request, CreditRequests $requests, string $creditRequest): JsonResponse
    {
        $this->mayRequestCredits($request);
        try {
            $row = $requests->cancel($request->user(), $creditRequest);
        } catch (FinanceRefused $e) {
            return $this->refused($e->getMessage());
        }

        return response()->json(['data' => $this->creditRequest($row)]);
    }

    /** Open refund, credit and price requests, oldest first, marked when the viewer may decide them. */
    public function pending(Request $request): JsonResponse
    {
        $me = $request->user();
        $canApprove = $me->can('finance.approve');
        $refunds = PaymentRefund::where('status', PaymentRefund::REQUESTED)->orderBy('created_at')->limit(100)->get();
        $credits = CreditRequest::where('status', CreditRequest::REQUESTED)->orderBy('created_at')->limit(100)->get();
        $prices = CreditPriceRequest::with('package')->where('status', CreditPriceRequest::REQUESTED)->orderBy('created_at')->limit(100)->get();

        return response()->json(['data' => [
            'refunds' => $refunds->map(fn ($r) => $this->refund($r) + ['you_requested' => $r->requested_by === $me->id, 'you_can_decide' => $canApprove && $r->requested_by !== $me->id])->values(),
            'credit_requests' => $credits->map(fn ($r) => $this->creditRequest($r) + ['you_requested' => $r->requested_by === $me->id, 'you_can_decide' => $canApprove && $r->requested_by !== $me->id])->values(),
            'price_requests' => $prices->map(fn ($r) => PriceController::present($r) + ['you_requested' => $r->requested_by === $me->id, 'you_can_decide' => $canApprove && $r->requested_by !== $me->id])->values(),
        ]]);
    }

    private function refund(PaymentRefund $r): array
    {
        $staff = $this->names(collect([$r->requested_by, $r->decided_by]));

        return [
            'id' => $r->id, 'payment_id' => $r->payment_id, 'payment_reference' => $r->payment?->reference,
            'kind' => $r->kind, 'reason' => $r->reason, 'note' => $r->note,
            'amount' => $r->amount, 'currency' => $r->currency, 'display_amount' => $r->money()->format(), 'status' => $r->status,
            'requested_by' => $staff->get($r->requested_by), 'decided_by' => $staff->get($r->decided_by),
            'decided_at' => $r->decided_at?->toIso8601String(), 'decision_note' => $r->decision_note, 'error_code' => $r->error_code,
            'credits_reversed' => $r->credits_reversed, 'credits_shortfall' => $r->credits_shortfall,
            'created_at' => $r->created_at->toIso8601String(), 'settled_at' => $r->settled_at?->toIso8601String(),
        ];
    }

    private function creditRequest(CreditRequest $r): array
    {
        $people = $this->names(collect([$r->requested_by, $r->decided_by, $r->user_id]));

        return [
            'id' => $r->id, 'kind' => $r->kind, 'person' => $people->get($r->user_id), 'person_id' => $r->user_id,
            'credits' => $r->credits, 'note' => $r->note, 'related_reference' => $r->related_reference, 'status' => $r->status,
            'requested_by' => $people->get($r->requested_by), 'decided_by' => $people->get($r->decided_by),
            'decided_at' => $r->decided_at?->toIso8601String(), 'decision_note' => $r->decision_note,
            'created_at' => $r->created_at->toIso8601String(),
        ];
    }

    /** @return Collection<string, string> */
    private function names(Collection $ids): Collection
    {
        return User::whereIn('id', $ids->filter()->unique()->values())->get(['id', 'first_name', 'last_name'])
            ->mapWithKeys(fn (User $u) => [$u->id => trim($u->first_name.' '.$u->last_name)]);
    }

    private function refused(string $message): JsonResponse
    {
        return response()->json(['message' => $message], 422);
    }
}
