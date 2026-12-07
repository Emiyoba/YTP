<?php

namespace App\Modules\Payments\Services;

use RuntimeException;

/** A refund request or decision that the rules do not allow (the message is safe to show to staff). */
class RefundRefused extends RuntimeException {}
