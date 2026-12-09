<?php

namespace App\Modules\Opportunities\Services;

use RuntimeException;

/** Raised inside the invitation transaction when the limit is reached, so the refusal is recorded after the rollback. */
class InvitationLimitReached extends RuntimeException {}
