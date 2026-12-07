<?php

namespace App\Modules\Payments\Services;

use App\Models\User;
use App\Modules\Payments\Fulfilment\PaymentFulfilment;
use App\Modules\Payments\Gateway\GatewayEvent;
use App\Modules\Payments\Gateway\GatewayException;
use App\Modules\Payments\Gateway\InvalidWebhook;
use App\Modules\Payments\Gateway\PaymentGateway;
use App\Modules\Payments\Gateway\PaymentRequest;
use App\Modules\Payments\Gateway\PaymentResult;
use App\Modules\Payments\Models\Payment;
use App\Modules\Payments\Models\PaymentEvent;
use App\Modules\Payments\Support\Money;
use App\Modules\Payments\Support\PaymentStatus;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * The payments ledger (M4.2, D-118). Every payment and everything that happened to it is recorded
 * here, and only here does a payment change status:
 *  - a success is accepted only when the provider's confirmed amount and currency match the payment
 *    (D-012); a mismatch flags the payment for staff and issues nothing;
 *  - each change runs in a transaction with the payment row locked, so repeated or simultaneous
 *    verifications and callbacks settle a payment once;
 *  - a provider message about a payment that is already final is recorded and changes nothing; a
 *    late success after YTP expired the payment is marked for reconciliation (M4.5);
 *  - provider calls are never made inside a database transaction.
 */
class PaymentLedger
{
    public function __construct(private readonly PaymentGateway $gateway) {}

    /**
     * Starts a payment, or returns the one already started with the same idempotency key. The
     * amount and details come from YTP's own records (for example a credit package), never from
     * the browser.
     *
     * @param  array<string, mixed>  $details  what is bought, fixed with the payment
     * @param  array<string, string>  $gatewayOptions  provider options (the test gateway's scenario)
     *
     * @throws PaymentConflict when the key was already used for a different payment
     */
    public function start(User $user, string $purpose, Money $amount, string $idempotencyKey, array $details = [], array $gatewayOptions = []): Payment
    {
        if (! in_array($purpose, Payment::PURPOSES, true) || $amount->isZero()) {
            throw new InvalidArgumentException('Unknown payment purpose or zero amount.');
        }

        $existing = $this->byKey($user, $purpose, $idempotencyKey);
        if ($existing === null) {
            try {
                $existing = DB::transaction(function () use ($user, $purpose, $amount, $idempotencyKey, $details) {
                    $payment = Payment::create([
                        'user_id' => $user->id,
                        'reference' => $this->nextReference(),
                        'purpose' => $purpose,
                        'amount' => $amount->amount,
                        'currency' => $amount->currency,
                        'provider' => $this->gateway->name(),
                        'status' => PaymentStatus::Pending,
                        'idempotency_key' => $idempotencyKey,
                        'details' => (object) $details,
                        'expires_at' => now()->addMinutes((int) config('payments.pending_expiry_minutes')),
                    ]);
                    $this->record($payment, PaymentEvent::INITIATED, ['amount' => $amount->amount, 'currency' => $amount->currency], actorId: $user->id);

                    return $payment;
                });
            } catch (UniqueConstraintViolationException) {
                // The same key arrived twice at once: the other request created the payment.
                $existing = $this->byKey($user, $purpose, $idempotencyKey) ?? throw new PaymentConflict;
            }
            if ($existing->wasRecentlyCreated) {
                $this->send($existing, $gatewayOptions);

                return $existing->refresh();
            }
        }

        if (! $existing->money()->equals($amount) || $existing->details != $details) {
            throw new PaymentConflict;
        }

        return $existing;
    }

    /**
     * Asks the provider for the outcome of a pending payment and records it. A final payment is
     * returned as it is.
     */
    public function verify(Payment $payment, ?string $actorId = null): Payment
    {
        if ($payment->status->isFinal() || $payment->provider_reference === null) {
            return $payment->refresh();
        }
        try {
            $result = $this->gateway->verify($payment->provider_reference);
        } catch (GatewayException $e) {
            $this->record($payment, PaymentEvent::GATEWAY_ERROR, ['error_code' => $e->errorCode, 'source' => 'verification'], actorId: $actorId);

            return $payment->refresh();
        }
        $this->apply($payment, $result, PaymentEvent::VERIFICATION, $actorId);

        return $payment->refresh();
    }

    /**
     * Handles a provider callback: checks it (signature, time), records it once by its event id and
     * applies it. Refund callbacks are handled with refunds (M4.4).
     *
     * @return string what happened: applied, pending, flagged, ignored, duplicate, unknown or refund
     *
     * @throws InvalidWebhook when the callback is not authentic
     */
    public function handleCallback(Request $request): string
    {
        $event = $this->gateway->parseWebhook($request);
        if ($event->type === GatewayEvent::REFUND && $event->refund !== null) {
            return app(PaymentRefunds::class)->applyCallback($event);
        }
        if ($event->payment === null) {
            return 'unknown';
        }
        $payment = Payment::where('provider', $this->gateway->name())->where('provider_reference', $event->providerReference)->first();
        if ($payment === null) {
            return 'unknown';
        }

        return $this->apply($payment, $event->payment, PaymentEvent::CALLBACK, null, $event->eventId);
    }

    /**
     * Expires pending payments past their expiry time (F12), after one last verification. Flagged
     * payments are left for staff.
     */
    public function expireStale(): int
    {
        $expired = 0;
        $due = Payment::where('status', PaymentStatus::Pending)->whereNull('flagged_at')->where('expires_at', '<=', now())->orderBy('expires_at')->limit(500)->get();
        foreach ($due as $payment) {
            $payment = $this->verify($payment);
            $expired += (int) DB::transaction(function () use ($payment) {
                $locked = Payment::whereKey($payment->id)->lockForUpdate()->first();
                if ($locked->status !== PaymentStatus::Pending || $locked->flagged_at !== null) {
                    return false;
                }
                $this->move($locked, PaymentStatus::Expired, 'expired_unconfirmed', ['source' => 'expiry']);

                return true;
            });
        }

        return $expired;
    }

    /**
     * Records a provider answer and settles the payment if the answer allows it.
     *
     * @return string applied, pending, flagged, ignored or duplicate
     */
    public function apply(Payment $payment, PaymentResult $result, string $source, ?string $actorId = null, ?string $providerEventId = null): string
    {
        return DB::transaction(function () use ($payment, $result, $source, $actorId, $providerEventId) {
            /** @var Payment $locked */
            $locked = Payment::whereKey($payment->id)->lockForUpdate()->first();
            // Events of one payment are serialised by the row lock, so this check is enough.
            if ($providerEventId !== null && PaymentEvent::where('provider', $locked->provider)->where('provider_event_id', $providerEventId)->exists()) {
                return 'duplicate';
            }
            $this->record($locked, $source, array_filter([
                'status' => $result->status->value,
                'amount' => $result->amount?->amount,
                'currency' => $result->amount?->currency,
                'uncertain' => $result->uncertain ?: null,
                'error_code' => $result->errorCode,
            ], fn ($v) => $v !== null), $providerEventId, $actorId);

            if ($locked->provider_reference === null && $result->providerReference !== '') {
                $locked->provider_reference = $result->providerReference;
                $locked->save();
            }

            if ($locked->status->isFinal()) {
                if ($result->status !== $locked->status && $result->status !== PaymentStatus::Pending) {
                    $this->record($locked, PaymentEvent::IGNORED, [
                        'status' => $result->status->value,
                        'late_success' => $result->status === PaymentStatus::Succeeded ?: null,
                    ] + ['reason' => 'already_'.$locked->status->value]);
                }

                return 'ignored';
            }

            return match ($result->status) {
                PaymentStatus::Pending => 'pending',
                PaymentStatus::Succeeded => $this->succeed($locked, $result),
                default => $this->fail($locked, $result, $source),
            };
        });
    }

    private function succeed(Payment $payment, PaymentResult $result): string
    {
        if ($payment->flagged_at !== null) {
            return 'flagged';
        }
        if ($result->amount === null || ! $result->amount->equals($payment->money())) {
            $reason = $result->amount !== null && $result->amount->currency !== $payment->currency ? 'currency_mismatch' : 'amount_mismatch';
            $payment->forceFill(['flagged_at' => now(), 'flag_reason' => $reason])->save();
            $this->record($payment, PaymentEvent::FLAGGED, ['reason' => $reason]);

            return 'flagged';
        }
        $this->move($payment, PaymentStatus::Succeeded, null, []);
        // M4.4: in the same transaction, so a success is always followed by its fulfilment.
        PaymentFulfilment::enqueue($payment);

        return 'applied';
    }

    private function fail(Payment $payment, PaymentResult $result, string $source): string
    {
        $this->move($payment, $result->status, $result->errorCode, ['source' => $source]);

        return 'applied';
    }

    /** @param array<string, mixed> $data */
    private function move(Payment $payment, PaymentStatus $to, ?string $errorCode, array $data): bool
    {
        $column = match ($to) {
            PaymentStatus::Succeeded => 'succeeded_at',
            PaymentStatus::Failed => 'failed_at',
            PaymentStatus::Cancelled => 'cancelled_at',
            PaymentStatus::Expired => 'expired_at',
            PaymentStatus::Pending => throw new InvalidArgumentException('A payment cannot move to pending.'),
        };
        $payment->forceFill(['status' => $to, $column => now(), 'error_code' => $errorCode])->save();
        $this->record($payment, PaymentEvent::STATUS_CHANGED, array_filter($data + ['error_code' => $errorCode], fn ($v) => $v !== null), toStatus: $to);

        return true;
    }

    /** Sends a new payment to the provider and records the answer. A refusal fails the payment. */
    private function send(Payment $payment, array $options): void
    {
        try {
            $result = $this->gateway->initiate(new PaymentRequest($payment->id, $payment->reference, $payment->money(), $payment->purpose, $options));
        } catch (GatewayException $e) {
            DB::transaction(function () use ($payment, $e) {
                $locked = Payment::whereKey($payment->id)->lockForUpdate()->first();
                $this->record($locked, PaymentEvent::GATEWAY_ERROR, ['error_code' => $e->errorCode, 'source' => 'initiate']);
                if ($locked->status === PaymentStatus::Pending) {
                    $this->move($locked, PaymentStatus::Failed, $e->errorCode, ['source' => 'initiate']);
                }
            });

            return;
        }
        $this->apply($payment, $result, PaymentEvent::GATEWAY_RESPONSE);
    }

    /** @param array<string, mixed> $data */
    private function record(Payment $payment, string $type, array $data, ?string $providerEventId = null, ?string $actorId = null, ?PaymentStatus $toStatus = null): void
    {
        PaymentEvent::create([
            'payment_id' => $payment->id,
            'type' => $type,
            'to_status' => $toStatus?->value,
            'provider' => $payment->provider,
            'provider_event_id' => $providerEventId,
            'data' => (object) array_filter($data, fn ($v) => $v !== null),
            'actor_id' => $actorId,
        ]);
    }

    private function byKey(User $user, string $purpose, string $key): ?Payment
    {
        return Payment::where('user_id', $user->id)->where('purpose', $purpose)->where('idempotency_key', $key)->first();
    }

    private function nextReference(): string
    {
        $n = (int) DB::selectOne("SELECT nextval('payment_reference_seq') AS n")->n;

        return sprintf('YTP-PAY-%s-%06d', now()->format('Y'), $n);
    }
}
