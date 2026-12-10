<?php

namespace App\Modules\Identity\Services;

use App\Models\User;
use App\Modules\Audit\AuditLogger;
use App\Modules\Identity\Events\RolesChanged;
use App\Modules\Identity\Models\Role;
use App\Modules\Identity\Policies\UserPolicy;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Administrative changes to other users' accounts. Authorisation of the actor
 * against the target is checked by UserPolicy before these are called; the
 * role-level and "last super administrator" rules are enforced here, inside
 * transactions with row locks so concurrent requests cannot break them.
 */
class UserAdministration
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function suspend(User $actor, User $target, string $reason): User
    {
        return DB::transaction(function () use ($actor, $target, $reason) {
            $target = User::whereKey($target->id)->lockForUpdate()->firstOrFail();

            if ($target->isSuspended()) {
                return $target;
            }

            if ($target->hasRole('super_admin')) {
                $this->ensureAnotherActiveSuperAdmin($target, 'suspend');
            }

            $target->forceFill(['status' => User::STATUS_SUSPENDED, 'suspended_at' => now()])->save();
            $this->audit->record('admin.user_suspended', $actor, $target,
                ['status' => User::STATUS_ACTIVE], ['status' => User::STATUS_SUSPENDED], ['reason' => $reason]);

            return $target;
        });
    }

    public function reactivate(User $actor, User $target): User
    {
        return DB::transaction(function () use ($actor, $target) {
            $target = User::whereKey($target->id)->lockForUpdate()->firstOrFail();

            if (! $target->isSuspended()) {
                return $target;
            }

            $target->forceFill(['status' => User::STATUS_ACTIVE, 'suspended_at' => null])->save();
            $this->audit->record('admin.user_reactivated', $actor, $target,
                ['status' => User::STATUS_SUSPENDED], ['status' => User::STATUS_ACTIVE]);

            return $target;
        });
    }

    /**
     * Replace the target's roles with exactly $slugs.
     *
     * @param  list<string>  $slugs
     */
    public function setRoles(User $actor, User $target, array $slugs): User
    {
        return DB::transaction(function () use ($actor, $target, $slugs) {
            $target = User::whereKey($target->id)->lockForUpdate()->firstOrFail();

            $current = $target->roles()->pluck('slug');
            $wanted = collect($slugs)->unique()->values();
            $added = $wanted->diff($current)->values();
            $removed = $current->diff($wanted)->values();

            if ($added->isEmpty() && $removed->isEmpty()) {
                return $target;
            }

            $this->ensureActorMayGrant($actor, $added->merge($removed));

            if ($removed->contains('super_admin')) {
                $this->ensureAnotherActiveSuperAdmin($target, 'remove the role from');
            }

            // Only changed rows are touched, so kept roles keep their original
            // assigned_by / assigned_at.
            $target->roles()->detach(Role::whereIn('slug', $removed)->pluck('id'));
            $target->roles()->attach(
                Role::whereIn('slug', $added)->pluck('id'),
                ['assigned_by' => $actor->id, 'assigned_at' => now()],
            );
            $target->unsetRelation('roles');

            $this->audit->record('admin.roles_changed', $actor, $target,
                ['roles' => $current->sort()->values()->all()],
                ['roles' => $wanted->sort()->values()->all()],
                ['added' => $added->all(), 'removed' => $removed->all()]);
            RolesChanged::dispatch($target, $actor, $added->all(), $removed->all());

            return $target;
        });
    }

    /** @param  Collection<int, string>  $changed */
    private function ensureActorMayGrant(User $actor, Collection $changed): void
    {
        $roles = Role::whereIn('slug', $changed)->get();
        $denied = $roles->reject(fn (Role $role) => UserPolicy::canGrant($actor, $role));

        if ($denied->isNotEmpty()) {
            throw ValidationException::withMessages([
                'roles' => 'You cannot grant or remove these roles: '.$denied->pluck('name')->implode(', ').'.',
            ]);
        }
    }

    private function ensureAnotherActiveSuperAdmin(User $target, string $action): void
    {
        $others = User::query()
            ->whereKeyNot($target->id)
            ->where('status', User::STATUS_ACTIVE)
            ->whereHas('roles', fn ($q) => $q->where('slug', 'super_admin'))
            ->lockForUpdate() // PostgreSQL: FOR UPDATE cannot be combined with COUNT
            ->pluck('id')
            ->count();

        if ($others === 0) {
            throw ValidationException::withMessages([
                'roles' => "You cannot {$action} the last active super administrator.",
            ]);
        }
    }
}
