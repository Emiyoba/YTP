<?php

namespace App\Modules\Mentorship\Console;

use App\Modules\Mentorship\Services\CheckIns;
use App\Modules\Mentorship\Services\Inactivity;
use Illuminate\Console\Command;

/** M7.9b (M7_9_PLAN §4.2, D-202): the daily monitoring round at 07:30 Africa/Lusaka: nudges, flags, check-ins and lapses. */
class MentorshipMonitoringTick extends Command
{
    protected $signature = 'ytp:mentorship-monitoring';

    protected $description = 'Nudge and flag quiet mentorships, send due check-ins and close lapsed ones';

    public function handle(Inactivity $inactivity, CheckIns $checkins): int
    {
        $quiet = $inactivity->run();
        $asked = $checkins->run();
        $this->info("Nudged {$quiet['nudged']}, flagged {$quiet['flagged']}, cleared {$quiet['cleared']}; check-ins sent {$asked['created']}, closed {$asked['closed']}.");

        return self::SUCCESS;
    }
}
