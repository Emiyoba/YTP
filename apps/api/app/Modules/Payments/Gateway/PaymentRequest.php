<?php

namespace App\Modules\Payments\Gateway;

use App\Modules\Payments\Support\Money;
use InvalidArgumentException;

/** What YTP asks a provider to collect. The amount comes from YTP's own records, never the browser. */
final class PaymentRequest
{
    /**
     * @param  string  $paymentId  YTP's internal payment id
     * @param  string  $reference  YTP's human-readable payment reference
     * @param  string  $purpose  why the money is collected, for example credit_purchase
     * @param  array<string, string>  $options  provider-specific options (for the test gateway, the scenario)
     */
    public function __construct(
        public readonly string $paymentId,
        public readonly string $reference,
        public readonly Money $amount,
        public readonly string $purpose,
        public readonly array $options = [],
    ) {
        if ($paymentId === '' || $reference === '' || $purpose === '') {
            throw new InvalidArgumentException('A payment request needs a payment id, a reference and a purpose.');
        }
        if ($amount->isZero()) {
            throw new InvalidArgumentException('A payment must be for more than zero.');
        }
    }
}
