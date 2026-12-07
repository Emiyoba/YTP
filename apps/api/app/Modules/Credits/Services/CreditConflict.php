<?php

namespace App\Modules\Credits\Services;

use RuntimeException;

/** The idempotency key or source was already used for a different credits movement. */
class CreditConflict extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('This credits movement conflicts with one already recorded.');
    }
}
