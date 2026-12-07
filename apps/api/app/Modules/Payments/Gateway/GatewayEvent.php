<?php

namespace App\Modules\Payments\Gateway;

use DateTimeImmutable;

/**
 * An authentic provider callback, read into YTP's terms. Exactly one of `payment` and `refund`
 * is set. `eventId` is the provider's own id for the message: the ledger records each id once,
 * so a repeated callback changes nothing.
 */
final class GatewayEvent
{
    public const PAYMENT = 'payment';

    public const REFUND = 'refund';

    public function __construct(
        public readonly string $eventId,
        public readonly string $type,
        public readonly string $providerReference,
        public readonly DateTimeImmutable $occurredAt,
        public readonly ?PaymentResult $payment = null,
        public readonly ?RefundResult $refund = null,
    ) {}
}
