<?php

namespace App\Modules\Payments\Gateway;

use App\Modules\Payments\Support\Money;
use App\Modules\Payments\Support\PaymentStatus;

/**
 * A provider's answer about a payment, in YTP's own terms. `amount` is what the provider says was
 * collected; the ledger compares it with the payment before accepting a success. `uncertain`
 * marks a pending answer caused by a timeout or provider error: the outcome is settled later by
 * verification, a callback or expiry.
 */
final class PaymentResult
{
    public function __construct(
        public readonly PaymentStatus $status,
        public readonly string $providerReference,
        public readonly ?Money $amount = null,
        public readonly bool $uncertain = false,
        public readonly ?string $errorCode = null,
        public readonly ?string $safeMessage = null,
    ) {}

    public static function uncertain(string $providerReference, string $errorCode): self
    {
        return new self(PaymentStatus::Pending, $providerReference, null, true, $errorCode, 'The payment provider did not answer in time. The payment is being checked.');
    }
}
