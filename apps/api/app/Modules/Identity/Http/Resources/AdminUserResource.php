<?php

namespace App\Modules\Identity\Http\Resources;

use App\Models\User;
use App\Modules\Identity\Models\Role;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A user as shown to IAZ staff in user management. Includes what an
 * administrator may do with this user, so the UI matches the server rules.
 *
 * @mixin User
 */
class AdminUserResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var User $user */
        $user = $this->resource;
        $actor = $request->user();

        return [
            'id' => $user->id,
            'first_name' => $user->first_name,
            'last_name' => $user->last_name,
            'full_name' => $user->full_name,
            'email' => $user->email,
            'email_verified' => $user->hasVerifiedEmail(),
            'status' => $user->status,
            'suspended_at' => $user->suspended_at?->toIso8601ZuluString(),
            'last_login_at' => $user->last_login_at?->toIso8601ZuluString(),
            'created_at' => $user->created_at?->toIso8601ZuluString(),
            'roles' => $user->roles->sortByDesc('rank')->values()->map(fn (Role $role) => [
                'slug' => $role->slug,
                'name' => $role->name,
            ]),
            'can' => [
                'suspend' => $actor->can('suspend', $user) && ! $user->isSuspended(),
                'reactivate' => $actor->can('reactivate', $user) && $user->isSuspended(),
                'assign_roles' => $actor->can('assignRoles', $user),
            ],
        ];
    }
}
