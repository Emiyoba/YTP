<?php

namespace App\Modules\Mentorship\Listeners;

use App\Modules\Identity\Events\RolesChanged;
use App\Modules\Mentorship\Services\MentorProfiles;

/** Losing the Mentor role pauses a published mentor profile at once (M7_1_DESIGN §9.1). */
class PauseProfileWhenMentorRoleRemoved
{
    public function __construct(private readonly MentorProfiles $profiles) {}

    public function handle(RolesChanged $event): void
    {
        if (in_array('mentor', $event->removed, true)) {
            $this->profiles->pauseForRoleLoss($event->target->id, $event->actor);
        }
    }
}
