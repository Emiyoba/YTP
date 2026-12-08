<?php

namespace App\Modules\Opportunities\Console;

use App\Modules\Opportunities\Services\JobAlerts;
use Illuminate\Console\Command;

/**
 * The daily job alerts (M3.9.1, D-128 J1): one notice per person with every new match from their
 * saved searches with alerts on. Running it again the same day sends nothing more. Logs counts only.
 */
class SendJobAlerts extends Command
{
    protected $signature = 'ytp:job-alerts';

    protected $description = 'Send the daily job alerts for saved searches';

    public function handle(JobAlerts $alerts): int
    {
        $counts = $alerts->dailyRound();
        $this->info("People alerted: {$counts['people']}; postings: {$counts['postings']}; held-back summaries: {$counts['summaries']}");

        return self::SUCCESS;
    }
}
