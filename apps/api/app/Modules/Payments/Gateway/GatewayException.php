<?php

namespace App\Modules\Payments\Gateway;

use RuntimeException;

/**
 * A provider refused a request. `errorCode` is stable and safe to store; `safeMessage` is safe to
 * show to the person. Neither carries provider payloads or personal data.
 */
class GatewayException extends RuntimeException
{
    public function __construct(
        public readonly string $errorCode,
        public readonly string $safeMessage,
    ) {
        parent::__construct("[{$errorCode}] {$safeMessage}");
    }
}
