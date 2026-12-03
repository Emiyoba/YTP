<?php

namespace App\Modules\Opportunities\Console;

use App\Modules\Opportunities\Services\Verifications;
use Illuminate\Console\Command;

/** Verified organisations whose 12 months have passed become expired (M3.2, D-104). Logs a count only. */
class ExpireOrganisationVerifications extends Command
{
    protected $signature = 'ytp:organisations-expire-verifications';

    protected $description = 'Mark organisation verifications older than 12 months as expired';

    public function handle(Verifications $verifications): int
    {
        $this->info('Organisation verifications expired: '.$verifications->expireDue());

        return self::SUCCESS;
    }
}
