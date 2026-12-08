<?php

namespace App\Modules\Opportunities\Console;

use App\Modules\Opportunities\Services\ApplicationNotices;
use Illuminate\Console\Command;

/** M3.10.1 (D-134 T2): emails the applications gathered in each hour that has ended, one email per person and posting. */
class SendApplicationEmails extends Command
{
    protected $signature = 'ytp:application-emails';

    protected $description = 'Send the grouped new-application emails for hours that have ended';

    public function handle(ApplicationNotices $notices): int
    {
        $this->info('Emails sent: '.$notices->sweep());

        return self::SUCCESS;
    }
}
