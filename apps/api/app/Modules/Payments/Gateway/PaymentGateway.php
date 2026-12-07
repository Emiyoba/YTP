<?php

namespace App\Modules\Payments\Gateway;

use Illuminate\Http\Request;

/**
 * The one way YTP talks to a payment provider (M4_PLAN §M4.1, ARCHITECTURE §5). Business code
 * depends only on this interface and its normalised results, never on a provider's own types.
 * A real provider is added only from its official documentation and sandbox credentials (D-013).
 *
 * A result never makes a payment succeed by itself: the payments ledger (M4.2) checks amount,
 * currency and reference before recording a success.
 */
interface PaymentGateway
{
    /** A short, stable name stored with each payment, for example "fake". */
    public function name(): string;

    /**
     * Asks the provider to collect a payment. Calling it again for the same payment returns the
     * same provider reference and never creates a second charge. A timeout or unclear answer
     * returns an uncertain pending result, never a failure.
     *
     * @throws GatewayException when the provider refuses the request
     */
    public function initiate(PaymentRequest $request): PaymentResult;

    /**
     * Asks the provider for the current outcome of a payment.
     *
     * @throws GatewayException when the provider does not know the reference
     */
    public function verify(string $providerReference): PaymentResult;

    /**
     * Asks the provider to return money for a payment error (F5). Calling it again with the same
     * refund id returns the same result and never refunds twice.
     *
     * @throws GatewayException when the payment cannot be refunded
     */
    public function refund(RefundRequest $request): RefundResult;

    /**
     * Checks and reads a provider callback. The signature and its time are checked here; the
     * ledger also ignores an event id it has already recorded.
     *
     * @throws InvalidWebhook when the callback is not authentic or cannot be read
     */
    public function parseWebhook(Request $request): GatewayEvent;
}
