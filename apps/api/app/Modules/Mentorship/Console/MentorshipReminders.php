<?php

namespace App\Modules\Mentorship\Console;

use App\Modules\Mentorship\Services\Reminders;
use Illuminate\Console\Command;

/** M7.8a (M7_8_PLAN §4.3, D-189): the morning reminder round, daily at 07:00 Africa/Lusaka. */
class MentorshipReminders extends Command
{
    protected $signature = 'ytp:mentorship-reminders';

    protected $description = 'Send due, overdue and waiting reminders for mentorships and programme places';

    public function handle(Reminders $reminders): int
    {
        $this->info('Reminders sent: '.$reminders->run());

        return self::SUCCESS;
    }
}
