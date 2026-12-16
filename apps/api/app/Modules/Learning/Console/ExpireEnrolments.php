<?php

namespace App\Modules\Learning\Console;

use App\Modules\Learning\Services\Enrolments;
use Illuminate\Console\Command;

/** M8.6 (A10, R15): 90 days after a provider leaves, its learners' active enrolments end; records are kept. Counts only. */
class ExpireEnrolments extends Command
{
    protected $signature = 'ytp:learning-expire-enrolments';

    protected $description = 'End active enrolments whose access ended (90 days after their provider left)';

    public function handle(Enrolments $enrolments): int
    {
        $this->info('Enrolments ended: '.$enrolments->expireEnded());

        return self::SUCCESS;
    }
}
