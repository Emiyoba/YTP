<?php

namespace App\Modules\Opportunities\Console;

use App\Modules\Opportunities\Services\JobAlerts;
use Illuminate\Console\Command;

/** M3.10.2 (D-134): matches postings that became public without being matched (an opening date, or a lost job). */
class MatchOpportunities extends Command
{
    protected $signature = 'ytp:opportunity-matches';

    protected $description = 'Send alerts and recommendations straight away for postings that became public and were not matched yet';

    public function handle(JobAlerts $alerts): int
    {
        $this->info('Postings matched: '.$alerts->sweep());

        return self::SUCCESS;
    }
}
