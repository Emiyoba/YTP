<?php

namespace App\Modules\Learning\Console;

use App\Modules\Learning\Services\Cohorts;
use App\Modules\Learning\Services\Enrolments;
use App\Modules\Learning\Services\LearnerNotices;
use Illuminate\Console\Command;

/**
 * M8.6 (A10, R15): 90 days after a provider leaves, its learners' active enrolments end; records are kept. M8.9: cohort
 * end dates end their enrolments the same way; cohort invitations past their date end, and ended ones lose their email
 * after 90 days (S14). Counts only.
 */
class ExpireEnrolments extends Command
{
    protected $signature = 'ytp:learning-expire-enrolments';

    protected $description = 'End active enrolments whose access ended, and tidy cohort invitations';

    public function handle(Enrolments $enrolments, Cohorts $cohorts, LearnerNotices $notices): int
    {
        $this->info('Enrolments ended: '.$enrolments->expireEnded());
        // M8.10 (N5): learners told once, 7 days before their access ends.
        $this->info('Access reminders sent: '.$notices->remindAccessEnding());
        $this->info('Cohort invitations tidied: '.$cohorts->sweepInvitations());

        return self::SUCCESS;
    }
}
