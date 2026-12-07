<?php

namespace Tests\Unit\Payments;

use App\Modules\Payments\Gateway\GatewayEvent;
use App\Modules\Payments\Gateway\GatewayException;
use App\Modules\Payments\Gateway\InvalidWebhook;
use App\Modules\Payments\Gateway\PaymentRequest;
use App\Modules\Payments\Gateway\PaymentsUnavailable;
use App\Modules\Payments\Gateway\RefundRequest;
use App\Modules\Payments\Gateways\Fake\FakeGateway;
use App\Modules\Payments\Gateways\Fake\FakeScenario;
use App\Modules\Payments\Support\Money;
use App\Modules\Payments\Support\PaymentStatus;
use App\Modules\Payments\Support\RefundStatus;
use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\Repository;
use Illuminate\Http\Request;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** M4.1 (M4_PLAN §M4.1, F8, F9): every FakeGateway scenario, refunds and signed callbacks. */
class FakeGatewayTest extends TestCase
{
    private const SECRET = 'test-only-fake-gateway-secret-0123456789';

    private FakeGateway $gateway;

    protected function setUp(): void
    {
        parent::setUp();
        $this->gateway = new FakeGateway(new Repository(new ArrayStore), self::SECRET, 'testing');
    }

    private function start(string $scenario = 'succeed', string $id = 'p1', int $amount = 5000, string $currency = 'ZMW'): string
    {
        return $this->gateway->initiate(new PaymentRequest($id, 'YTP-PAY-'.$id, new Money($amount, $currency), 'credit_purchase', ['scenario' => $scenario]))->providerReference;
    }

    /** @return array<string, array{string, PaymentStatus, ?int, ?string}> */
    public static function outcomes(): array
    {
        return [
            'success' => ['succeed', PaymentStatus::Succeeded, 5000, 'ZMW'],
            'failure' => ['fail', PaymentStatus::Failed, 5000, 'ZMW'],
            'stays pending' => ['pending', PaymentStatus::Pending, null, null],
            'cancelled' => ['cancel', PaymentStatus::Cancelled, 5000, 'ZMW'],
            'expired' => ['expire', PaymentStatus::Expired, 5000, 'ZMW'],
            'timeout, then found' => ['timeout', PaymentStatus::Succeeded, 5000, 'ZMW'],
            'wrong amount' => ['wrong_amount', PaymentStatus::Succeeded, 5100, 'ZMW'],
            'wrong currency' => ['wrong_currency', PaymentStatus::Succeeded, 5000, 'USD'],
        ];
    }

    #[DataProvider('outcomes')]
    public function test_each_scenario_is_pending_at_first_and_verifies_to_its_outcome(string $scenario, PaymentStatus $status, ?int $amount, ?string $currency): void
    {
        $started = $this->gateway->initiate(new PaymentRequest('p1', 'YTP-PAY-1', new Money(5000, 'ZMW'), 'credit_purchase', ['scenario' => $scenario]));
        $this->assertSame(PaymentStatus::Pending, $started->status);
        $this->assertSame('FAKE-p1', $started->providerReference);
        $this->assertSame($scenario === 'timeout', $started->uncertain);

        $result = $this->gateway->verify('FAKE-p1');
        $this->assertSame($status, $result->status);
        $this->assertSame($amount, $result->amount?->amount);
        $this->assertSame($currency, $result->amount?->currency);
        $this->assertSame($status === PaymentStatus::Failed ? 'declined' : ($status === PaymentStatus::Cancelled ? 'cancelled' : ($status === PaymentStatus::Expired ? 'expired' : null)), $result->errorCode);
    }

    public function test_a_timeout_is_uncertain_never_a_failure(): void
    {
        $result = $this->gateway->initiate(new PaymentRequest('p1', 'YTP-PAY-1', new Money(5000, 'ZMW'), 'credit_purchase', ['scenario' => 'timeout']));
        $this->assertSame(PaymentStatus::Pending, $result->status);
        $this->assertTrue($result->uncertain);
        $this->assertSame('timeout', $result->errorCode);
        $this->assertNotNull($result->safeMessage);
    }

    public function test_a_late_success_is_pending_first_and_succeeds_later(): void
    {
        $ref = $this->start('late_success');
        $this->assertSame(PaymentStatus::Pending, $this->gateway->verify($ref)->status);
        $this->assertSame(PaymentStatus::Succeeded, $this->gateway->verify($ref)->status);
        $this->assertSame(PaymentStatus::Succeeded, $this->gateway->verify($ref)->status);
    }

    public function test_starting_the_same_payment_twice_never_creates_a_second_charge(): void
    {
        $first = $this->start('succeed', 'p1');
        $second = $this->start('fail', 'p1');
        $this->assertSame($first, $second);
        // The first request's scenario stands: no second payment was created.
        $this->assertSame(PaymentStatus::Succeeded, $this->gateway->verify($first)->status);

        $this->expectExceptionObject(new GatewayException('duplicate_reference', 'This payment was already started with different details.'));
        $this->start('succeed', 'p1', 9999);
    }

    public function test_bad_requests_and_unknown_references_are_refused(): void
    {
        foreach ([
            fn () => $this->start('no_such_scenario'),
            fn () => $this->gateway->verify('FAKE-unknown'),
            fn () => $this->gateway->refund(new RefundRequest('r1', 'FAKE-unknown', new Money(100, 'ZMW'))),
            fn () => $this->gateway->paymentCallback('FAKE-unknown'),
        ] as $i => $call) {
            try {
                $call();
                $this->fail("call {$i} accepted");
            } catch (GatewayException $e) {
                $this->assertContains($e->errorCode, ['unknown_scenario', 'unknown_reference'], "call {$i}");
            }
        }
        $this->expectException(InvalidArgumentException::class);
        new PaymentRequest('p1', 'YTP-PAY-1', new Money(0, 'ZMW'), 'credit_purchase');
    }

    public function test_scenarios_cover_the_plan(): void
    {
        $this->assertSame(
            ['succeed', 'fail', 'pending', 'cancel', 'expire', 'timeout', 'wrong_amount', 'wrong_currency', 'late_success'],
            array_map(fn ($s) => $s->value, FakeScenario::cases()),
        );
    }

    public function test_refunds_are_idempotent_partial_and_never_more_than_paid(): void
    {
        $ref = $this->start('succeed', 'p1', 5000);

        $first = $this->gateway->refund(new RefundRequest('r1', $ref, new Money(2000, 'ZMW')));
        $this->assertSame(RefundStatus::Succeeded, $first->status);
        $this->assertSame('FAKE-RF-r1', $first->providerRefundReference);
        // The same refund again returns the same result and refunds nothing more.
        $again = $this->gateway->refund(new RefundRequest('r1', $ref, new Money(2000, 'ZMW')));
        $this->assertEquals($first, $again);

        $this->assertSame(RefundStatus::Succeeded, $this->gateway->refund(new RefundRequest('r2', $ref, new Money(3000, 'ZMW')))->status);
        foreach ([[new Money(1, 'ZMW'), 'refund_too_large'], [new Money(100, 'USD'), 'refund_currency']] as [$amount, $code]) {
            try {
                $this->gateway->refund(new RefundRequest('r3', $ref, $amount));
                $this->fail("{$code} accepted");
            } catch (GatewayException $e) {
                $this->assertSame($code, $e->errorCode);
            }
        }
    }

    public function test_a_failed_refund_does_not_count_and_only_successful_payments_refund(): void
    {
        $ref = $this->start('succeed', 'p1', 5000);
        $failed = $this->gateway->refund(new RefundRequest('r1', $ref, new Money(5000, 'ZMW'), ['scenario' => 'refund_fail']));
        $this->assertSame(RefundStatus::Failed, $failed->status);
        $this->assertSame('refund_declined', $failed->errorCode);
        $this->assertSame(RefundStatus::Succeeded, $this->gateway->refund(new RefundRequest('r2', $ref, new Money(5000, 'ZMW')))->status);

        foreach (['fail', 'pending', 'cancel', 'expire'] as $i => $scenario) {
            $other = $this->start($scenario, "q{$i}");
            try {
                $this->gateway->refund(new RefundRequest("rq{$i}", $other, new Money(100, 'ZMW')));
                $this->fail("{$scenario} refunded");
            } catch (GatewayException $e) {
                $this->assertSame('not_refundable', $e->errorCode);
            }
        }
    }

    private function request(array $callback): Request
    {
        return Request::create('/api/v1/payments/callbacks/fake', 'POST', server: collect($callback['headers'])
            ->mapWithKeys(fn ($v, $k) => ['HTTP_'.strtoupper(str_replace('-', '_', $k)) => $v])->all(), content: $callback['body']);
    }

    public function test_a_signed_payment_callback_is_read_into_ytp_terms(): void
    {
        $ref = $this->start('succeed', 'p1', 5000);
        $event = $this->gateway->parseWebhook($this->request($this->gateway->paymentCallback($ref, 'evt_1')));

        $this->assertSame('evt_1', $event->eventId);
        $this->assertSame(GatewayEvent::PAYMENT, $event->type);
        $this->assertSame($ref, $event->providerReference);
        $this->assertSame(PaymentStatus::Succeeded, $event->payment?->status);
        $this->assertTrue((new Money(5000, 'ZMW'))->equals($event->payment->amount));
        $this->assertNull($event->refund);
        // The same event can arrive twice; it reads the same (the ledger records each id once).
        $this->assertEquals($event, $this->gateway->parseWebhook($this->request($this->gateway->paymentCallback($ref, 'evt_1', $event->occurredAt->getTimestamp()))));
    }

    public function test_a_signed_refund_callback_is_read_into_ytp_terms(): void
    {
        $ref = $this->start('succeed', 'p1', 5000);
        $this->gateway->refund(new RefundRequest('r1', $ref, new Money(1500, 'ZMW')));
        $event = $this->gateway->parseWebhook($this->request($this->gateway->refundCallback($ref, 'r1', 'evt_2')));

        $this->assertSame(GatewayEvent::REFUND, $event->type);
        $this->assertSame(RefundStatus::Succeeded, $event->refund?->status);
        $this->assertSame('r1', $event->refund->refundId);
        $this->assertSame(1500, $event->refund->amount?->amount);
        $this->assertNull($event->payment);
    }

    public function test_callbacks_that_are_unsigned_forged_tampered_stale_or_unreadable_are_refused(): void
    {
        $ref = $this->start('succeed', 'p1');
        $good = $this->gateway->paymentCallback($ref, 'evt_1');
        $header = FakeGateway::SIGNATURE_HEADER;
        $time = time();
        $forger = new FakeGateway(new Repository(new ArrayStore), str_repeat('x', 40), 'testing');
        $forgerRef = $forger->initiate(new PaymentRequest('p1', 'YTP-PAY-p1', new Money(5000, 'ZMW'), 'credit_purchase'))->providerReference;
        $sign = fn (string $body, int $t) => [$header => "t={$t},v1=".hash_hmac('sha256', $t.'.'.$body, self::SECRET)];

        $cases = [
            'missing' => [['body' => $good['body'], 'headers' => []], 'signature_missing'],
            'malformed' => [['body' => $good['body'], 'headers' => [$header => 'v1=abc']], 'signature_missing'],
            'other secret' => [$forger->paymentCallback($forgerRef, 'evt_9'), 'signature_invalid'],
            'tampered body' => [['body' => str_replace('5000', '9000', $good['body']), 'headers' => $good['headers']], 'signature_invalid'],
            'stale' => [$this->gateway->paymentCallback($ref, 'evt_3', $time - FakeGateway::TOLERANCE - 5), 'signature_stale'],
            'future' => [$this->gateway->paymentCallback($ref, 'evt_4', $time + FakeGateway::TOLERANCE + 5), 'signature_stale'],
            'not json' => [['body' => 'nope', 'headers' => $sign('nope', $time)], 'payload_invalid'],
            'bad status' => [['body' => $b = json_encode(['event_id' => 'e', 'type' => 'payment', 'provider_reference' => $ref, 'status' => 'paid', 'amount' => 1, 'currency' => 'ZMW', 'occurred_at' => $time]), 'headers' => $sign($b, $time)], 'payload_invalid'],
            'bad currency' => [['body' => $c = json_encode(['event_id' => 'e', 'type' => 'payment', 'provider_reference' => $ref, 'status' => 'succeeded', 'amount' => 1, 'currency' => 'EUR', 'occurred_at' => $time]), 'headers' => $sign($c, $time)], 'payload_invalid'],
            'bad type' => [['body' => $d = json_encode(['event_id' => 'e', 'type' => 'other', 'provider_reference' => $ref, 'status' => 'succeeded', 'amount' => 1, 'currency' => 'ZMW', 'occurred_at' => $time]), 'headers' => $sign($d, $time)], 'payload_invalid'],
            'string amount' => [['body' => $e = json_encode(['event_id' => 'e', 'type' => 'payment', 'provider_reference' => $ref, 'status' => 'succeeded', 'amount' => '1', 'currency' => 'ZMW', 'occurred_at' => $time]), 'headers' => $sign($e, $time)], 'payload_invalid'],
        ];
        foreach ($cases as $name => [$callback, $code]) {
            try {
                $this->gateway->parseWebhook($this->request($callback));
                $this->fail("{$name} accepted");
            } catch (InvalidWebhook $e) {
                $this->assertSame($code, $e->errorCode, $name);
            }
        }
    }

    public function test_it_refuses_to_run_outside_local_and_testing_or_with_a_short_secret(): void
    {
        foreach (['production', 'staging', 'e2e', ''] as $environment) {
            try {
                new FakeGateway(new Repository(new ArrayStore), self::SECRET, $environment);
                $this->fail("{$environment} accepted");
            } catch (PaymentsUnavailable) {
                $this->addToAssertionCount(1);
            }
        }
        $this->assertSame('fake', (new FakeGateway(new Repository(new ArrayStore), self::SECRET, 'local'))->name());
        $this->expectException(PaymentsUnavailable::class);
        new FakeGateway(new Repository(new ArrayStore), 'short', 'testing');
    }
}
