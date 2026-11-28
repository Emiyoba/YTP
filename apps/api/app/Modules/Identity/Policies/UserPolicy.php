<?php

namespace App\Modules\Identity\Policies;

use App\Models\User;
use App\Modules\Identity\Models\Role;

/**
 * Who may see and manage which accounts (D-021).
 *
 * Rules, beyond holding the permission:
 *  - nobody manages their own account through admin actions;
 *  - an actor manages only users ranked strictly below them
 *    (super administrators may manage other super administrators);
 *  - only super administrators grant or remove staff-level roles; other
 *    roles can be granted below the actor's own rank (see canGrant).
 * The "last super administrator" rule is enforced in UserAdministration.
 */
class UserPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->hasPermission('users.view');
    }

    public function view(User $actor, User $target): bool
    {
        return $actor->hasPermission('users.view');
    }

    public function suspend(User $actor, User $target): bool
    {
        return $actor->hasPermission('users.manage') && $this->outranks($actor, $target);
    }

    public function reactivate(User $actor, User $target): bool
    {
        return $actor->hasPermission('users.manage') && $this->outranks($actor, $target);
    }

    public function assignRoles(User $actor, User $target): bool
    {
        return $actor->hasPermission('roles.assign') && $this->outranks($actor, $target);
    }

    /** Approve or reject the target's role requests (never one's own). */
    public function reviewRoleRequest(User $actor, User $target): bool
    {
        return $actor->hasPermission('role_requests.review') && $this->outranks($actor, $target);
    }

    /**
     * Whether the actor may grant or remove this specific role.
     * Staff-level roles (IAZ staff, admin, super admin) only by a super admin;
     * other roles by anyone with roles.assign who outranks the role.
     */
    public static function canGrant(User $actor, Role $role): bool
    {
        if ($actor->hasRole('super_admin')) {
            return true;
        }

        return ! $role->isStaff() && $role->rank < $actor->highestRank();
    }

    private function outranks(User $actor, User $target): bool
    {
        if ($actor->is($target)) {
            return false;
        }

        if ($actor->hasRole('super_admin')) {
            return true;
        }

        return $actor->highestRank() > $target->highestRank();
    }
}
