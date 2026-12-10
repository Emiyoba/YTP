<?php

namespace App\Modules\Identity\Events;

use App\Models\User;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * A person's roles were changed by an administrator (UserAdministration::setRoles). Dispatched inside the
 * same transaction, so listeners' changes commit or roll back with it. Used by M7.2 to pause a mentor
 * profile when the Mentor role is removed.
 */
class RolesChanged
{
    use Dispatchable;

    /**
     * @param  list<string>  $added
     * @param  list<string>  $removed
     */
    public function __construct(public readonly User $target, public readonly ?User $actor, public readonly array $added, public readonly array $removed) {}
}
