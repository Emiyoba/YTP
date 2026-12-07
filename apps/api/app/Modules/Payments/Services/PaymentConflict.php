<?php

namespace App\Modules\Payments\Services;

use RuntimeException;

/** The idempotency key was already used for a different payment. */
class PaymentConflict extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('This request was already used for a different payment. Start again.');
    }
}
