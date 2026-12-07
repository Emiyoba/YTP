<?php

namespace Tests\Feature\Payments;

use App\Models\User;
use App\Modules\Credits\Services\CreditLedger;
use App\Modules\Payments\Gateway\GatewayEvent;
use App\Modules\Payments\Gateway\PaymentGateway;
use App\Modules\Payments\Gateway\PaymentRequest;
use App\Modules\Payments\Gateway\PaymentResult;
use App\Modules\Payments\Gateway\RefundRequest;
use App\Modules\Payments\Gateway\RefundResult;
use App\Modules\Payments\Models\Payment;
use App\Modules\Payments\Models\PaymentEvent;
use App\Modules\Payments\Models\PaymentRefund;
use App\Modules\Payments\Services\PaymentLedger;
use App\Modules\Payments\Services\PaymentRefunds;
use App\Modules\Payments\Services\RefundRefused;
use App\Modules\Payments\Support\PaymentStatus;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Str;
use Tests\Feature\Identity\IdentityTestCase;

/** M4.4 refunds of payment errors and provider reversals (D-120; F5, F7). */
class PaymentRefundTest extends IdentityTestCase
{
    private User $person;

    private User $requester;

    private User $approver;

    private PaymentRefunds $refunds;

    protected function setUp(): void
    {
        parent::setUp();
        Artisan::call('ytp:credit-packages-test');
        $this->person = $this->user('youth');
        $this->requester = $this->user('youth');
        $this->approver = $this->user('youth');
        $this->refunds = app(PaymentRefunds::class);
    }

    /** A paid, delivered purchase of 50 credits. */
    private function paid(string $scenario = 'succeed'): Payment
    {
        $id = $this->actingAs($this->person)->postJson('/api/v1/me/credits/purchases', [
            'package' => 'test-50', 'country' => 'ZM', 'accept_terms' => true, 'idempotency_key' => Str::random(24), 'scenario' => $scenario,
        ])->assertCreated()->json('data.id');

        return app(PaymentLedger::class)->verify(Payment::findOrFail($id));
    }

    private function balance(): int
    {
        return app(CreditLedger::class)->balance($this->person);
    }

    private function spend(int $credits): void
    {
        app(CreditLedger::class)->use($this->person, $credits, 'Used on a test service', 'test', Str::random(8), Str::random(20));
    }

    public function test_an_approved_error_refund_returns_the_money_and_takes_the_credits_back(): void
    {
        $payment = $this->paid();
        $this->assertSame(50, $this->balance());

        $refund = $this->refunds->request($payment, 'double_charge', 'Charged twice for the same order.', $this->requester);
        $this->assertSame([PaymentRefund::REQUESTED, 5000, 'ZMW'], [$refund->status, $refund->amount, $refund->currency]);
        $this->assertSame(50, $this->balance(), 'nothing happens before approval');

        $refund = $this->refunds->decide($refund, $this->approver, true, 'Confirmed with the provider statement.');
        $this->assertSame(PaymentRefund::SUCCEEDED, $refund->status);
        $this->assertNotNull($refund->provider_refund_reference);
        $this->assertSame([50, 0], [$refund->credits_reversed, $refund->credits_shortfall]);
        $this->assertNotNull($refund->credit_reversal_journal_id);
        $this->assertSame(0, $this->balance());
        $types = $payment->events()->pluck('type')->all();
        foreach ([PaymentEvent::REFUND_REQUESTED, PaymentEvent::REFUND_DECIDED, PaymentEvent::REFUND_SETTLED] as $type) {
            $this->assertContains($type, $types);
        }
        // The payment itself stays succeeded: the refund is its own record.
        $this->assertSame(PaymentStatus::Succeeded, $payment->refresh()->status);
    }

    public function test_spent_credits_leave_a_shortfall_and_the_balance_never_goes_below_zero(): void
    {
        $payment = $this->paid();
        $this->spend(30);
        $refund = $this->refunds->decide($this->refunds->request($payment, 'unauthorised', 'The card holder did not make this payment.', $this->requester), $this->approver, true);
        $this->assertSame([20, 30], [$refund->credits_reversed, $refund->credits_shortfall]);
        $this->assertSame(0, $this->balance());
    }

    public function test_two_people_are_needed_and_a_rejected_request_changes_nothing(): void
    {
        $payment = $this->paid();
        $refund = $this->refunds->request($payment, 'not_delivered', 'The credits never reached the account.', $this->requester);
        try {
            $this->refunds->decide($refund, $this->requester, true);
            $this->fail('The requester approved their own refund.');
        } catch (RefundRefused $e) {
            $this->assertStringContainsString('someone other', $e->getMessage());
        }
        $this->assertSame(PaymentRefund::REQUESTED, $refund->refresh()->status);

        $refund = $this->refunds->decide($refund, $this->approver, false, 'The credits were delivered.');
        $this->assertSame(PaymentRefund::REJECTED, $refund->status);
        $this->assertSame(50, $this->balance());
        $this->expectException(RefundRefused::class);
        $this->refunds->decide($refund, $this->approver, true);
    }

    public function test_only_errors_are_refunded_and_only_once(): void
    {
        $payment = $this->paid();
        try {
            $this->refunds->request($payment, 'changed_my_mind', 'I no longer want these credits.', $this->requester);
            $this->fail('A refund for a change of mind was accepted.');
        } catch (\InvalidArgumentException) {
            $this->addToAssertionCount(1);
        }
        $this->refunds->request($payment, 'double_charge', 'Charged twice for the same order.', $this->requester);
        $this->expectException(RefundRefused::class);
        $this->refunds->request($payment, 'double_charge', 'Charged twice for the same order.', $this->requester);
    }

    public function test_an_unsuccessful_payment_cannot_be_refunded(): void
    {
        $payment = $this->paid('fail');
        $this->expectException(RefundRefused::class);
        $this->refunds->request($payment, 'double_charge', 'Charged twice for the same order.', $this->requester);
    }

    public function test_a_provider_reversal_takes_back_what_is_left_and_records_the_shortfall(): void
    {
        $payment = $this->paid();
        $this->spend(45);
        $refund = $this->refunds->recordProviderReversal($payment, 'Chargeback notice received from the bank.', $this->requester);
        $this->assertSame([PaymentRefund::PROVIDER_REVERSAL, PaymentRefund::CHARGEBACK, PaymentRefund::SUCCEEDED], [$refund->kind, $refund->reason, $refund->status]);
        $this->assertSame([5, 45], [$refund->credits_reversed, $refund->credits_shortfall]);
        $this->assertSame(0, $this->balance());
        $this->assertContains(PaymentEvent::PROVIDER_REVERSAL, $payment->events()->pluck('type')->all());
    }

    public function test_a_failed_refund_at_the_provider_keeps_the_credits_and_the_payment_can_be_refunded_again(): void
    {
        $payment = $this->paid();
        $gateway = app(PaymentGateway::class);
        $this->app->instance(PaymentGateway::class, new class($gateway) implements PaymentGateway
        {
            public function __construct(private readonly PaymentGateway $inner) {}

            public function name(): string
            {
                return $this->inner->name();
            }

            public function initiate(PaymentRequest $r): PaymentResult
            {
                return $this->inner->initiate($r);
            }

            public function verify(string $providerReference): PaymentResult
            {
                return $this->inner->verify($providerReference);
            }

            public function refund(RefundRequest $r): RefundResult
            {
                return $this->inner->refund(new RefundRequest($r->refundId, $r->providerReference, $r->amount, ['scenario' => 'refund_fail']));
            }

            public function parseWebhook(Request $request): GatewayEvent
            {
                return $this->inner->parseWebhook($request);
            }
        });
        $refunds = app(PaymentRefunds::class);
        $refund = $refunds->decide($refunds->request($payment, 'double_charge', 'Charged twice for the same order.', $this->requester), $this->approver, true);
        $this->assertSame(PaymentRefund::FAILED, $refund->status);
        $this->assertSame(50, $this->balance());
        $this->assertSame(PaymentRefund::REQUESTED, $refunds->request($payment, 'double_charge', 'Charged twice; second attempt.', $this->requester)->status);
    }

    public function test_a_refund_callback_is_applied_once(): void
    {
        $payment = $this->paid();
        $refund = $this->refunds->decide($this->refunds->request($payment, 'double_charge', 'Charged twice for the same order.', $this->requester), $this->approver, true);
        $callback = app(PaymentGateway::class)->refundCallback($payment->provider_reference, $refund->id);
        $server = collect($callback['headers'])->mapWithKeys(fn ($v, $k) => ['HTTP_'.strtoupper(str_replace('-', '_', $k)) => $v])->all();
        $send = fn () => $this->call('POST', '/api/v1/payments/callbacks/fake', [], [], [], $server + ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'], $callback['body']);

        $send()->assertOk();
        $send()->assertOk();
        $this->assertSame(1, PaymentEvent::where('payment_id', $payment->id)->where('type', PaymentEvent::CALLBACK)->count());
        $this->assertSame(0, $this->balance());
        $this->assertSame(1, PaymentRefund::where('payment_id', $payment->id)->count());
    }
}
