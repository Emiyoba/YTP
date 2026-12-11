<?php

namespace App\Modules\Mentorship\Listeners;

use App\Modules\Identity\Events\RolesChanged;
use App\Modules\Mentorship\Services\Affiliations;
use App\Modules\Mentorship\Services\MentorProfiles;
use App\Modules\Mentorship\Services\MentorshipRequests;
use App\Modules\Mentorship\Services\Mentorships;

/**
 * Losing the Mentor role pauses a published mentor profile at once (M7.2), ends the person's affiliations
 * with organisations (M7.3 §4.3), cancels requests waiting for them and ends their mentorships as mentor
 * (M7.4, K7).
 */
class PauseProfileWhenMentorRoleRemoved
{
    public function __construct(
        private readonly MentorProfiles $profiles,
        private readonly Affiliations $affiliations,
        private readonly MentorshipRequests $requests,
        private readonly Mentorships $mentorships,
    ) {}

    public function handle(RolesChanged $event): void
    {
        if (in_array('mentor', $event->removed, true)) {
            $this->profiles->pauseForRoleLoss($event->target->id, $event->actor);
            $this->affiliations->endForRoleLoss($event->target->id, $event->actor);
            $this->requests->cancelForRoleLoss($event->target->id, $event->actor);
            $this->mentorships->endForRoleLoss($event->target->id, $event->actor);
        }
    }
}
