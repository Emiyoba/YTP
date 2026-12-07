<?php

namespace App\Modules\Payments\Gateway;

use App\Modules\Payments\Support\Money;
use App\Modules\Payments\Support\RefundStatus;

/** A provider's answer about a refund, in YTP's own terms. */
final class RefundResult
{
    public function __construct(
        public readonly RefundStatus $status,
        public readonly string $refundId,
        public readonly ?string $providerRefundReference = null,
        public readonly ?Money $amount = null,
        public readonly ?string $errorCode = null,
        public readonly ?string $safeMessage = null,
    ) {}
}
