<?php

namespace App\Modules\Mentorship\Console;

use App\Modules\Mentorship\Services\Sessions;
use Illuminate\Console\Command;

/** M7.5a (L7, D-161): unconfirmed proposals and reschedule requests lapse; one reminder about 24 hours before each session. Idempotent. */
class MentorshipSessionTick extends Command
{
    protected $signature = 'ytp:mentorship-sessions';

    protected $description = 'Lapse unconfirmed session proposals and send session reminders';

    public function handle(Sessions $sessions): int
    {
        [$lapsed, $reminders] = $sessions->tick();
        $this->info("Lapsed: {$lapsed}; reminders: {$reminders}");

        return self::SUCCESS;
    }
}
