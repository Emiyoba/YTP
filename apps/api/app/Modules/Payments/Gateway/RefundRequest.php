<?php

namespace App\Modules\Payments\Gateway;

use App\Modules\Payments\Support\Money;
use InvalidArgumentException;

/** A refund of a payment error (F5, D-115), approved by two people before it is sent. */
final class RefundRequest
{
    /**
     * @param  string  $refundId  YTP's internal refund id (the provider's idempotency key)
     * @param  string  $providerReference  the provider's reference of the payment being refunded
     * @param  array<string, string>  $options  provider-specific options
     */
    public function __construct(
        public readonly string $refundId,
        public readonly string $providerReference,
        public readonly Money $amount,
        public readonly array $options = [],
    ) {
        if ($refundId === '' || $providerReference === '') {
            throw new InvalidArgumentException('A refund request needs a refund id and the payment reference.');
        }
        if ($amount->isZero()) {
            throw new InvalidArgumentException('A refund must be for more than zero.');
        }
    }
}
