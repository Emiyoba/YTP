<?php

namespace App\Modules\Payments\Gateway;

use RuntimeException;

/** No usable payment gateway is configured for this environment. */
class PaymentsUnavailable extends RuntimeException {}
