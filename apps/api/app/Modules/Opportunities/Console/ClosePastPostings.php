<?php

namespace App\Modules\Opportunities\Console;

use App\Modules\Opportunities\Services\Postings;
use Illuminate\Console\Command;

/** Published postings past their closing date are closed (M3.3, D-105). Logs a count only. */
class ClosePastPostings extends Command
{
    protected $signature = 'ytp:postings-close-past';

    protected $description = 'Close published postings whose closing date has passed';

    public function handle(Postings $postings): int
    {
        $this->info('Postings closed: '.$postings->closeExpired());

        return self::SUCCESS;
    }
}
