<?php

namespace App\Modules\Entitlements\Console;

use App\Modules\Entitlements\Services\EndingNotices;
use Illuminate\Console\Command;

/**
 * The daily round of allowance notices (M5a §1, D-139): 14 days before a grant ends and on the day it
 * ends, unless a new grant follows on. Each notice is sent once. Logs counts only.
 */
class SendEntitlementNotices extends Command
{
    protected $signature = 'ytp:entitlement-notices';

    protected $description = 'Tell organisations and people that a higher limit ends soon or today';

    public function handle(EndingNotices $notices): int
    {
        $counts = $notices->dailyRound();
        $this->info("Ending soon: {$counts['soon']}; ending today: {$counts['today']}");

        return self::SUCCESS;
    }
}
