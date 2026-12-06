<?php

namespace App\Modules\Opportunities\Console;

use App\Modules\Opportunities\Services\OpportunityNotifier;
use Illuminate\Console\Command;

/**
 * The daily round of notices (M3.8, D-113): new-application digests, postings closing soon and
 * verifications expiring soon. Each reminder is sent once. Logs counts only.
 */
class SendOpportunityReminders extends Command
{
    protected $signature = 'ytp:opportunity-reminders';

    protected $description = 'Send the daily new-application digests and closing and verification reminders';

    public function handle(OpportunityNotifier $notifier): int
    {
        $counts = $notifier->dailyRound();
        $this->info("Digests: {$counts['digests']}; closing soon: {$counts['closing']}; verification expiring: {$counts['expiring']}");

        return self::SUCCESS;
    }
}
