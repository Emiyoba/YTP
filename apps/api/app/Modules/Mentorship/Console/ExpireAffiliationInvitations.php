<?php

namespace App\Modules\Mentorship\Console;

use App\Modules\Mentorship\Services\Affiliations;
use Illuminate\Console\Command;

/** M7.3 (J4, D-151): mentor affiliation invitations expire after 14 days. Idempotent. */
class ExpireAffiliationInvitations extends Command
{
    protected $signature = 'ytp:mentor-affiliations-expire';

    protected $description = 'Mark mentor affiliation invitations past their date as expired';

    public function handle(Affiliations $affiliations): int
    {
        $this->info('Expired: '.$affiliations->expire());

        return self::SUCCESS;
    }
}
