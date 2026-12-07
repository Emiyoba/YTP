<?php

namespace App\Modules\Payments\Support;

/** Where a refund of a payment error stands (F5, D-115). Only a pending refund moves. */
enum RefundStatus: string
{
    case Pending = 'pending';
    case Succeeded = 'succeeded';
    case Failed = 'failed';

    public function isFinal(): bool
    {
        return $this !== self::Pending;
    }

    public function canMoveTo(self $to): bool
    {
        return $this === self::Pending && $to !== self::Pending;
    }
}
