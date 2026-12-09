<?php

namespace App\Modules\Entitlements\Services;

use RuntimeException;

/** An entitlement request or decision the rules do not allow (the message is safe to show). */
class EntitlementRefused extends RuntimeException {}
