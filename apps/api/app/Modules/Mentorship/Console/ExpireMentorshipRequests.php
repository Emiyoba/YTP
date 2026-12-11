<?php

namespace App\Modules\Mentorship\Console;

use App\Modules\Mentorship\Services\MentorshipRequests;
use Illuminate\Console\Command;

/** M7.4 (H13, K2, D-156): requests whose 7-day wait is over expire; a lapsed organisation offer goes back to the coordinators. Idempotent. */
class ExpireMentorshipRequests extends Command
{
    protected $signature = 'ytp:mentorship-requests-expire';

    protected $description = 'Expire mentorship requests whose wait is over, and return lapsed organisation offers';

    public function handle(MentorshipRequests $requests): int
    {
        $this->info('Expired or returned: '.$requests->expire());

        return self::SUCCESS;
    }
}
