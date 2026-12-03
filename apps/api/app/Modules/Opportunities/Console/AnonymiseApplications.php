<?php

namespace App\Modules\Opportunities\Console;

use App\Modules\Opportunities\Services\Applications;
use Illuminate\Console\Command;

/** Applications to postings closed more than 12 months ago are anonymised, unless selected (M3.5, item D5). */
class AnonymiseApplications extends Command
{
    protected $signature = 'ytp:applications-anonymise';

    protected $description = 'Anonymise applications 12 months after their posting closed (selected applicants excepted)';

    public function handle(Applications $applications): int
    {
        $this->info('Applications anonymised: '.$applications->anonymiseDue());

        return self::SUCCESS;
    }
}
