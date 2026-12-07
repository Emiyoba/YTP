<?php

namespace App\Modules\Finance\Services;

use RuntimeException;

/** A finance request or decision the rules do not allow (the message is safe to show to staff). */
class FinanceRefused extends RuntimeException {}
