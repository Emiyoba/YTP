<?php

namespace App\Modules\Payments\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Payments\Models\Payment;
use App\Modules\Payments\Models\PaymentEvent;
use App\Modules\Payments\Services\PaymentLedger;
use App\Modules\Payments\Support\PaymentStatus;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The signed-in person's own payments (M4.2, D-118): list, one payment with its history, and
 * "check again". Nobody else's payment is visible (404). Starting a payment needs a credit package
 * with a server-side price, so it arrives with packages in M4.4.
 */
class PaymentController extends Controller
{
    public function __construct(private readonly PaymentLedger $ledger) {}

    public function index(Request $request): JsonResponse
    {
        $request->validate(['page' => ['nullable', 'integer', 'min:1']]);
        $page = Payment::where('user_id', $request->user()->id)->latest()->orderByDesc('id')->paginate(20);

        return response()->json([
            'data' => collect($page->items())->map(fn (Payment $p) => self::summary($p))->all(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    public function show(Request $request, string $payment): JsonResponse
    {
        return response()->json(['data' => self::detail($this->own($request, $payment))]);
    }

    public function verify(Request $request, string $payment): JsonResponse
    {
        $own = $this->own($request, $payment);

        return response()->json(['data' => self::detail($this->ledger->verify($own, $request->user()->id))]);
    }

    private function own(Request $request, string $id): Payment
    {
        $payment = Payment::where('user_id', $request->user()->id)->whereKey($id)->first();
        abort_if($payment === null, 404);

        return $payment;
    }

    /** @return array<string, mixed> */
    public static function summary(Payment $p): array
    {
        return [
            'id' => $p->id,
            'reference' => $p->reference,
            'purpose' => $p->purpose,
            'amount' => $p->amount,
            'currency' => $p->currency,
            'display_amount' => $p->money()->format(),
            // A flagged payment is being checked by staff; the person sees it as still being checked.
            'status' => $p->status->value,
            'being_checked' => $p->status === PaymentStatus::Pending,
            'message' => self::message($p),
            'details' => $p->details,
            'created_at' => $p->created_at->toIso8601String(),
            'expires_at' => $p->expires_at->toIso8601String(),
            'settled_at' => ($p->succeeded_at ?? $p->failed_at ?? $p->cancelled_at ?? $p->expired_at)?->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    public static function detail(Payment $p): array
    {
        return self::summary($p) + [
            // The person's own history, in plain terms: what YTP did and what the provider answered.
            'history' => $p->events()->get()
                ->filter(fn (PaymentEvent $e) => in_array($e->type, [PaymentEvent::INITIATED, PaymentEvent::STATUS_CHANGED], true))
                ->map(fn (PaymentEvent $e) => ['what' => $e->type === PaymentEvent::INITIATED ? 'started' : $e->to_status, 'at' => $e->created_at->toIso8601String()])
                ->values()->all(),
        ];
    }

    private static function message(Payment $p): string
    {
        return match ($p->status) {
            PaymentStatus::Pending => 'The payment is being checked.',
            PaymentStatus::Succeeded => 'The payment was successful.',
            PaymentStatus::Failed => 'The payment did not go through. No money was taken.',
            PaymentStatus::Cancelled => 'The payment was cancelled.',
            PaymentStatus::Expired => 'The payment was not completed in time.',
        };
    }
}
