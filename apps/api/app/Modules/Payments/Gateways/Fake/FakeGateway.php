<?php

namespace App\Modules\Payments\Gateways\Fake;

use App\Modules\Payments\Gateway\GatewayEvent;
use App\Modules\Payments\Gateway\GatewayException;
use App\Modules\Payments\Gateway\InvalidWebhook;
use App\Modules\Payments\Gateway\PaymentGateway;
use App\Modules\Payments\Gateway\PaymentRequest;
use App\Modules\Payments\Gateway\PaymentResult;
use App\Modules\Payments\Gateway\PaymentsUnavailable;
use App\Modules\Payments\Gateway\RefundRequest;
use App\Modules\Payments\Gateway\RefundResult;
use App\Modules\Payments\Support\Money;
use App\Modules\Payments\Support\PaymentStatus;
use App\Modules\Payments\Support\RefundStatus;
use DateTimeImmutable;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * A pretend payment provider for development and tests (M4_PLAN §M4.1, F8, D-013). No real money
 * moves and nothing it returns is a receipt. It refuses to run outside the local and testing
 * environments, and its callbacks are signed so the real callback path (signature, time, repeated
 * events) is exercised.
 *
 * Its "provider side" state lives in the cache, as a real provider's would live outside YTP's
 * database. The test scenario is chosen per payment with the `scenario` option.
 */
final class FakeGateway implements PaymentGateway
{
    /** The only environments it runs in. Browser tests run as `local`. */
    public const ENVIRONMENTS = ['local', 'testing'];

    public const SIGNATURE_HEADER = 'X-Fake-Gateway-Signature';

    /** Seconds a callback's signed time may differ from now. */
    public const TOLERANCE = 300;

    private const PREFIX = 'payments:fake:';

    private const TTL = 86400;

    public function __construct(
        private readonly Repository $cache,
        private readonly string $secret,
        string $environment,
    ) {
        if (! in_array($environment, self::ENVIRONMENTS, true)) {
            throw new PaymentsUnavailable("The test payment gateway cannot run in the [{$environment}] environment.");
        }
        if (strlen($secret) < 32) {
            throw new PaymentsUnavailable('The test payment gateway needs a callback secret of at least 32 characters.');
        }
    }

    public function name(): string
    {
        return 'fake';
    }

    public function initiate(PaymentRequest $request): PaymentResult
    {
        $scenario = FakeScenario::tryFrom($request->options['scenario'] ?? FakeScenario::Succeed->value)
            ?? throw new GatewayException('unknown_scenario', 'This test scenario does not exist.');
        $reference = 'FAKE-'.$request->paymentId;

        $existing = $this->state($reference);
        if ($existing !== null) {
            if ($existing['amount'] !== $request->amount->amount || $existing['currency'] !== $request->amount->currency) {
                throw new GatewayException('duplicate_reference', 'This payment was already started with different details.');
            }

            return new PaymentResult(PaymentStatus::Pending, $reference);
        }

        $this->save($reference, [
            'amount' => $request->amount->amount,
            'currency' => $request->amount->currency,
            'scenario' => $scenario->value,
            'verifications' => 0,
            'refunds' => [],
        ]);

        return $scenario === FakeScenario::Timeout
            ? PaymentResult::uncertain($reference, 'timeout')
            : new PaymentResult(PaymentStatus::Pending, $reference);
    }

    public function verify(string $providerReference): PaymentResult
    {
        $state = $this->state($providerReference) ?? throw $this->unknown();
        $state['verifications']++;
        $this->save($providerReference, $state);

        return $this->outcome($providerReference, $state);
    }

    public function refund(RefundRequest $request): RefundResult
    {
        $state = $this->state($request->providerReference) ?? throw $this->unknown();
        if (isset($state['refunds'][$request->refundId])) {
            return $this->refundResult($request->refundId, $state['refunds'][$request->refundId]);
        }

        $paid = $this->outcome($request->providerReference, $state);
        if ($paid->status !== PaymentStatus::Succeeded || $paid->amount === null) {
            throw new GatewayException('not_refundable', 'Only a successful payment can be refunded.');
        }
        if ($request->amount->currency !== $paid->amount->currency) {
            throw new GatewayException('refund_currency', 'A refund must be in the currency of the payment.');
        }
        $refunded = array_sum(array_map(
            fn (array $r) => $r['status'] === RefundStatus::Succeeded->value ? $r['amount'] : 0,
            $state['refunds'],
        ));
        if ($refunded + $request->amount->amount > $paid->amount->amount) {
            throw new GatewayException('refund_too_large', 'A refund cannot be more than what is left of the payment.');
        }

        $failed = ($request->options['scenario'] ?? null) === 'refund_fail';
        $state['refunds'][$request->refundId] = [
            'status' => $failed ? RefundStatus::Failed->value : RefundStatus::Succeeded->value,
            'amount' => $request->amount->amount,
            'currency' => $request->amount->currency,
        ];
        $this->save($request->providerReference, $state);

        return $this->refundResult($request->refundId, $state['refunds'][$request->refundId]);
    }

    public function parseWebhook(Request $request): GatewayEvent
    {
        $header = (string) $request->header(self::SIGNATURE_HEADER, '');
        if (! preg_match('/^t=(\d{1,12}),v1=([0-9a-f]{64})$/', $header, $m)) {
            throw new InvalidWebhook('signature_missing', 'The callback is not signed.');
        }
        $body = (string) $request->getContent();
        if (! hash_equals($this->sign((int) $m[1], $body), $m[2])) {
            throw new InvalidWebhook('signature_invalid', 'The callback signature does not match.');
        }
        if (abs(time() - (int) $m[1]) > self::TOLERANCE) {
            throw new InvalidWebhook('signature_stale', 'The callback is too old or from the future.');
        }

        try {
            $data = json_decode($body, true, 8, JSON_THROW_ON_ERROR);
            if (! is_array($data) || ! is_string($data['event_id'] ?? null) || ! is_string($data['provider_reference'] ?? null)
                || ! is_int($data['occurred_at'] ?? null) || ! is_int($data['amount'] ?? null) || ! is_string($data['currency'] ?? null)) {
                throw new InvalidArgumentException('fields');
            }
            $amount = new Money($data['amount'], $data['currency']);
            $occurred = (new DateTimeImmutable)->setTimestamp($data['occurred_at']);

            return match ($data['type'] ?? null) {
                GatewayEvent::PAYMENT => new GatewayEvent($data['event_id'], GatewayEvent::PAYMENT, $data['provider_reference'], $occurred,
                    payment: new PaymentResult(PaymentStatus::from((string) ($data['status'] ?? '')), $data['provider_reference'], $amount)),
                GatewayEvent::REFUND => new GatewayEvent($data['event_id'], GatewayEvent::REFUND, $data['provider_reference'], $occurred,
                    refund: new RefundResult(RefundStatus::from((string) ($data['status'] ?? '')), (string) ($data['refund_id'] ?? ''), 'FAKE-RF-'.($data['refund_id'] ?? ''), $amount)),
                default => throw new InvalidArgumentException('type'),
            };
        } catch (\JsonException|\ValueError|InvalidArgumentException) {
            throw new InvalidWebhook('payload_invalid', 'The callback could not be read.');
        }
    }

    /**
     * A signed callback carrying the payment's current outcome, as the provider would send it.
     * For tests and development only; it does not count as a verification.
     *
     * @return array{body: string, headers: array<string, string>}
     */
    public function paymentCallback(string $providerReference, ?string $eventId = null, ?int $signedAt = null): array
    {
        $state = $this->state($providerReference) ?? throw $this->unknown();
        $result = $this->outcome($providerReference, $state);
        $amount = $result->amount ?? new Money($state['amount'], $state['currency']);

        return $this->signed([
            'event_id' => $eventId ?? 'evt_'.Str::uuid()->toString(),
            'type' => GatewayEvent::PAYMENT,
            'provider_reference' => $providerReference,
            'status' => $result->status->value,
            'amount' => $amount->amount,
            'currency' => $amount->currency,
            'occurred_at' => $signedAt ?? time(),
        ], $signedAt);
    }

    /**
     * A signed callback carrying a refund's outcome. For tests and development only.
     *
     * @return array{body: string, headers: array<string, string>}
     */
    public function refundCallback(string $providerReference, string $refundId, ?string $eventId = null, ?int $signedAt = null): array
    {
        $state = $this->state($providerReference) ?? throw $this->unknown();
        $refund = $state['refunds'][$refundId] ?? throw new GatewayException('unknown_refund', 'The refund was not found at the provider.');

        return $this->signed([
            'event_id' => $eventId ?? 'evt_'.Str::uuid()->toString(),
            'type' => GatewayEvent::REFUND,
            'provider_reference' => $providerReference,
            'refund_id' => $refundId,
            'status' => $refund['status'],
            'amount' => $refund['amount'],
            'currency' => $refund['currency'],
            'occurred_at' => $signedAt ?? time(),
        ], $signedAt);
    }

    /** @param array{amount: int, currency: string, scenario: string, verifications: int} $state */
    private function outcome(string $reference, array $state): PaymentResult
    {
        $amount = new Money($state['amount'], $state['currency']);
        $succeeded = fn (Money $m) => new PaymentResult(PaymentStatus::Succeeded, $reference, $m);

        return match (FakeScenario::from($state['scenario'])) {
            FakeScenario::Succeed, FakeScenario::Timeout => $succeeded($amount),
            FakeScenario::Fail => new PaymentResult(PaymentStatus::Failed, $reference, $amount, false, 'declined', 'The payment was declined.'),
            FakeScenario::Pending => new PaymentResult(PaymentStatus::Pending, $reference),
            FakeScenario::Cancel => new PaymentResult(PaymentStatus::Cancelled, $reference, $amount, false, 'cancelled', 'The payment was cancelled.'),
            FakeScenario::Expire => new PaymentResult(PaymentStatus::Expired, $reference, $amount, false, 'expired', 'The payment request expired.'),
            FakeScenario::WrongAmount => $succeeded(new Money($amount->amount + 100, $amount->currency)),
            FakeScenario::WrongCurrency => $succeeded(new Money($amount->amount, $amount->currency === 'ZMW' ? 'USD' : 'ZMW')),
            FakeScenario::LateSuccess => $state['verifications'] <= 1 ? new PaymentResult(PaymentStatus::Pending, $reference) : $succeeded($amount),
        };
    }

    /** @param array{status: string, amount: int, currency: string} $refund */
    private function refundResult(string $refundId, array $refund): RefundResult
    {
        $failed = $refund['status'] === RefundStatus::Failed->value;

        return new RefundResult(
            RefundStatus::from($refund['status']),
            $refundId,
            'FAKE-RF-'.$refundId,
            new Money($refund['amount'], $refund['currency']),
            $failed ? 'refund_declined' : null,
            $failed ? 'The refund was declined by the provider.' : null,
        );
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{body: string, headers: array<string, string>}
     */
    private function signed(array $payload, ?int $signedAt): array
    {
        $body = json_encode($payload, JSON_THROW_ON_ERROR);
        $time = $signedAt ?? time();

        return ['body' => $body, 'headers' => [self::SIGNATURE_HEADER => "t={$time},v1=".$this->sign($time, $body)]];
    }

    private function sign(int $time, string $body): string
    {
        return hash_hmac('sha256', $time.'.'.$body, $this->secret);
    }

    /** @return array<string, mixed>|null */
    private function state(string $reference): ?array
    {
        $state = $this->cache->get(self::PREFIX.$reference);

        return is_array($state) ? $state : null;
    }

    /** @param array<string, mixed> $state */
    private function save(string $reference, array $state): void
    {
        $this->cache->put(self::PREFIX.$reference, $state, self::TTL);
    }

    private function unknown(): GatewayException
    {
        return new GatewayException('unknown_reference', 'The payment was not found at the provider.');
    }
}
