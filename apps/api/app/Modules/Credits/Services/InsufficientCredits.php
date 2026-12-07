<?php

namespace App\Modules\Credits\Services;

use RuntimeException;

/** A person's credit balance would go below zero. */
class InsufficientCredits extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('Not enough credits.');
    }
}
