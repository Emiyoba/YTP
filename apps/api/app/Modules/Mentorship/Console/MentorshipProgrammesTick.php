<?php

namespace App\Modules\Mentorship\Console;

use App\Modules\Mentorship\Services\Programmes;
use Illuminate\Console\Command;

/**
 * M7.7a (D-179, P5, P8): the daily programme round in Africa/Lusaka. Applications open and close on their
 * dates, programmes start and complete, the 14-day completion notice goes out, places not confirmed in 7 days
 * lapse and offers not answered in 7 days come back to the coordinators. Idempotent.
 */
class MentorshipProgrammesTick extends Command
{
    protected $signature = 'ytp:mentorship-programmes';

    protected $description = 'Move mentorship programmes along their dates and lapse unconfirmed places and unanswered offers';

    public function handle(Programmes $programmes): int
    {
        $this->info('Programme moves and lapses: '.$programmes->tick());

        return self::SUCCESS;
    }
}
