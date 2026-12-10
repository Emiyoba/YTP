<?php

namespace App\Modules\Mentorship\Listeners;

use App\Modules\Identity\Events\RolesChanged;
use App\Modules\Mentorship\Services\Affiliations;
use App\Modules\Mentorship\Services\MentorProfiles;

/**
 * Losing the Mentor role pauses a published mentor profile at once (M7.2) and ends the person's
 * affiliations with organisations (M7.3 §4.3).
 */
class PauseProfileWhenMentorRoleRemoved
{
    public function __construct(private readonly MentorProfiles $profiles, private readonly Affiliations $affiliations) {}

    public function handle(RolesChanged $event): void
    {
        if (in_array('mentor', $event->removed, true)) {
            $this->profiles->pauseForRoleLoss($event->target->id, $event->actor);
            $this->affiliations->endForRoleLoss($event->target->id, $event->actor);
        }
    }
}
