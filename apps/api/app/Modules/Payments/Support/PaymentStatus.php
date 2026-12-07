<?php

namespace App\Modules\Payments\Support;

/**
 * Where a payment stands (M4_PLAN §M4.1). Only a pending payment moves, and only to a final
 * status; a final status never changes. Late or repeated provider messages are recorded as events
 * and never change a final status; refunds are separate records.
 */
enum PaymentStatus: string
{
    case Pending = 'pending';
    case Succeeded = 'succeeded';
    case Failed = 'failed';
    case Cancelled = 'cancelled';
    case Expired = 'expired';

    public function isFinal(): bool
    {
        return $this !== self::Pending;
    }

    public function canMoveTo(self $to): bool
    {
        return $this === self::Pending && $to !== self::Pending;
    }
}
