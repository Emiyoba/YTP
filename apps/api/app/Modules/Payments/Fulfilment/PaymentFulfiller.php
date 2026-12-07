<?php

namespace App\Modules\Payments\Fulfilment;

use App\Modules\Payments\Models\Payment;

/**
 * Delivers what a successful payment bought, and takes it back after a refund (M4.4, D-120). One
 * fulfiller per payment purpose, named in `payments.fulfillers`; the payments module never depends
 * on what was bought. Both methods must be safe to call more than once.
 */
interface PaymentFulfiller
{
    /** Delivers the purchase once; returns a short outcome code (for example credits_issued). */
    public function fulfil(Payment $payment): string;

    /**
     * Takes back what the payment delivered, as far as possible (F5).
     *
     * @return array{journal_id: ?string, reversed: int, shortfall: int}
     */
    public function takeBack(Payment $payment, string $reason, string $key): array;
}
