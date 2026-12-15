<?php

namespace App\Modules\Learning\Listeners;

use App\Modules\Identity\Events\RolesChanged;
use App\Modules\Learning\Services\Providers;

/** Losing the Training Partner role withdraws the person's trainer provider record (M8.2 §11.1). */
class WithdrawTrainerWhenRoleRemoved
{
    public function __construct(private readonly Providers $providers) {}

    public function handle(RolesChanged $event): void
    {
        if (in_array('training_partner', $event->removed, true)) {
            $this->providers->withdrawForRoleLoss($event->target->id, $event->actor);
        }
    }
}
