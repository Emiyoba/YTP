<?php

namespace App\Modules\Payments\Services;

use App\Models\User;
use App\Modules\Payments\Fulfilment\PaymentFulfilment;
use App\Modules\Payments\Gateway\GatewayEvent;
use App\Modules\Payments\Gateway\GatewayException;
use App\Modules\Payments\Gateway\PaymentGateway;
use App\Modules\Payments\Gateway\RefundRequest;
use App\Modules\Payments\Gateway\RefundResult;
use App\Modules\Payments\Models\Payment;
use App\Modules\Payments\Models\PaymentEvent;
use App\Modules\Payments\Models\PaymentRefund;
use App\Modules\Payments\Support\PaymentStatus;
use App\Modules\Payments\Support\RefundStatus;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Refunds of payment errors and provider reversals (M4.4, D-120; F5: credits are non-refundable).
 *  - An error refund (double charge, not delivered, unauthorised) is for the whole payment. One
 *    person requests it and a different person approves it (two-person control, F7); only then is
 *    it sent to the provider. When the provider confirms it, the credits from the payment are taken
 *    back as far as the balance allows, and any shortfall is recorded.
 *  - A provider reversal (a chargeback the bank or provider made) is recorded as done and takes back
 *    the credits left in the same way.
 * The staff screens and permissions that use this service are M4.5.
 */
class PaymentRefunds
{
    public function __construct(
        private readonly PaymentGateway $gateway,
        private readonly PaymentFulfilment $fulfilment,
    ) {}

    /** @throws RefundRefused */
    public function request(Payment $payment, string $reason, string $note, User $requester): PaymentRefund
    {
        if (! in_array($reason, PaymentRefund::ERROR_REASONS, true)) {
            throw new InvalidArgumentException('Unknown refund reason.');
        }

        return DB::transaction(function () use ($payment, $reason, $note, $requester) {
            $locked = $this->refundable($payment);
            $refund = PaymentRefund::create([
                'payment_id' => $locked->id,
                'kind' => PaymentRefund::ERROR_REFUND,
                'reason' => $reason,
                'note' => $note,
                'amount' => $locked->amount,
                'currency' => $locked->currency,
                'status' => PaymentRefund::REQUESTED,
                'requested_by' => $requester->id,
            ]);
            $this->event($locked, PaymentEvent::REFUND_REQUESTED, ['refund_id' => $refund->id, 'reason' => $reason], $requester->id);

            return $refund;
        });
    }

    /**
     * Approves or rejects a requested refund. The person who asked cannot decide. An approved refund
     * is sent to the provider straight away.
     *
     * @throws RefundRefused
     */
    public function decide(PaymentRefund $refund, User $decider, bool $approve, ?string $note = null): PaymentRefund
    {
        $refund = DB::transaction(function () use ($refund, $decider, $approve, $note) {
            $locked = PaymentRefund::whereKey($refund->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== PaymentRefund::REQUESTED) {
                throw new RefundRefused('This refund has already been decided.');
            }
            if ($locked->requested_by === $decider->id) {
                throw new RefundRefused('A refund must be approved by someone other than the person who requested it.');
            }
            $locked->forceFill([
                'status' => $approve ? PaymentRefund::PENDING : PaymentRefund::REJECTED,
                'decided_by' => $decider->id,
                'decided_at' => now(),
                'decision_note' => $note,
            ])->save();
            $this->event($locked->payment, PaymentEvent::REFUND_DECIDED, ['refund_id' => $locked->id, 'approved' => $approve], $decider->id);

            return $locked;
        });

        if ($refund->status === PaymentRefund::PENDING) {
            $this->send($refund);
        }

        return $refund->refresh();
    }

    /** Applies a provider callback about a refund. */
    public function applyCallback(GatewayEvent $event): string
    {
        $refund = PaymentRefund::find($event->refund->refundId);
        if ($refund === null || $refund->payment->provider_reference !== $event->providerReference) {
            return 'unknown';
        }
        if (PaymentEvent::where('provider', $refund->payment->provider)->where('provider_event_id', $event->eventId)->exists()) {
            return 'duplicate';
        }
        PaymentEvent::create([
            'payment_id' => $refund->payment_id, 'type' => PaymentEvent::CALLBACK, 'provider' => $refund->payment->provider,
            'provider_event_id' => $event->eventId, 'data' => ['refund_id' => $refund->id, 'status' => $event->refund->status->value],
        ]);

        return $this->settle($refund, $event->refund);
    }

    /**
     * Records a reversal the bank or provider made (for example a card chargeback) and takes back the
     * credits left from the payment. The balance never goes below zero; the shortfall is recorded.
     *
     * @throws RefundRefused
     */
    public function recordProviderReversal(Payment $payment, string $note, User $recorder): PaymentRefund
    {
        $refund = DB::transaction(function () use ($payment, $note, $recorder) {
            $locked = $this->refundable($payment);
            $refund = PaymentRefund::create([
                'payment_id' => $locked->id,
                'kind' => PaymentRefund::PROVIDER_REVERSAL,
                'reason' => PaymentRefund::CHARGEBACK,
                'note' => $note,
                'amount' => $locked->amount,
                'currency' => $locked->currency,
                'status' => PaymentRefund::SUCCEEDED,
                'requested_by' => $recorder->id,
                'decided_at' => now(),
                'settled_at' => now(),
            ]);
            $this->event($locked, PaymentEvent::PROVIDER_REVERSAL, ['refund_id' => $refund->id], $recorder->id);

            return $refund;
        });
        $this->takeBack($refund);

        return $refund->refresh();
    }

    private function send(PaymentRefund $refund): void
    {
        $payment = $refund->payment;
        try {
            $result = $this->gateway->refund(new RefundRequest($refund->id, (string) $payment->provider_reference, $refund->money()));
        } catch (GatewayException $e) {
            $this->settle($refund, new RefundResult(RefundStatus::Failed, $refund->id, null, null, $e->errorCode, $e->safeMessage));

            return;
        }
        $this->settle($refund, $result);
    }

    /** @return string applied, ignored or pending */
    private function settle(PaymentRefund $refund, RefundResult $result): string
    {
        if ($result->status === RefundStatus::Pending) {
            return 'pending';
        }
        $settled = DB::transaction(function () use ($refund, $result) {
            $locked = PaymentRefund::whereKey($refund->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== PaymentRefund::PENDING) {
                return null;
            }
            $ok = $result->status === RefundStatus::Succeeded;
            $locked->forceFill([
                'status' => $ok ? PaymentRefund::SUCCEEDED : PaymentRefund::FAILED,
                'provider_refund_reference' => $result->providerRefundReference,
                'error_code' => $ok ? null : $result->errorCode,
                'settled_at' => now(),
            ])->save();
            $this->event($locked->payment, PaymentEvent::REFUND_SETTLED, ['refund_id' => $locked->id, 'status' => $locked->status, 'error_code' => $locked->error_code]);

            return $locked;
        });
        if ($settled === null) {
            return 'ignored';
        }
        if ($settled->status === PaymentRefund::SUCCEEDED) {
            $this->takeBack($settled);
        }

        return 'applied';
    }

    /** Takes back what the payment delivered (F5), once per refund, and records the result. */
    private function takeBack(PaymentRefund $refund): void
    {
        $result = $this->fulfilment->fulfiller($refund->payment->purpose)
            ->takeBack($refund->payment, $refund->kind === PaymentRefund::PROVIDER_REVERSAL ? 'Payment reversed by the provider' : 'Payment refunded: '.str_replace('_', ' ', $refund->reason), 'refund:'.$refund->id);
        PaymentRefund::whereKey($refund->id)->update([
            'credit_reversal_journal_id' => $result['journal_id'],
            'credits_reversed' => $result['reversed'],
            'credits_shortfall' => $result['shortfall'],
        ]);
    }

    /** Locks a payment that can still be refunded: successful and not already refunded. */
    private function refundable(Payment $payment): Payment
    {
        $locked = Payment::whereKey($payment->id)->lockForUpdate()->firstOrFail();
        if ($locked->status !== PaymentStatus::Succeeded) {
            throw new RefundRefused('Only a successful payment can be refunded.');
        }
        if (PaymentRefund::where('payment_id', $locked->id)->whereIn('status', [PaymentRefund::REQUESTED, PaymentRefund::PENDING, PaymentRefund::SUCCEEDED])->exists()) {
            throw new RefundRefused('This payment already has a refund or reversal.');
        }

        return $locked;
    }

    /** @param array<string, mixed> $data */
    private function event(Payment $payment, string $type, array $data, ?string $actorId = null): void
    {
        PaymentEvent::create([
            'payment_id' => $payment->id, 'type' => $type, 'provider' => $payment->provider,
            'data' => (object) array_filter($data, fn ($v) => $v !== null), 'actor_id' => $actorId,
        ]);
    }
}
