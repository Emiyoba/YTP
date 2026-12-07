<?php

namespace App\Modules\Identity\Http\Resources;

use App\Models\User;
use App\Modules\Identity\Models\Role;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The signed-in user as the web app needs it: identity, roles, permissions
 * and the workspaces they may open. Never includes secrets.
 *
 * @mixin User
 */
class MeResource extends JsonResource
{
    public static $wrap = 'user';

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var User $user */
        $user = $this->resource;
        $names = config('rbac.workspaces');

        return [
            'id' => $user->id,
            'first_name' => $user->first_name,
            'last_name' => $user->last_name,
            'full_name' => $user->full_name,
            'email' => $user->email,
            'email_verified' => $user->hasVerifiedEmail(),
            'status' => $user->status,
            'roles' => $user->roles->sortByDesc('rank')->values()->map(fn (Role $role) => [
                'slug' => $role->slug,
                'name' => $role->name,
                'workspace' => $role->workspace,
            ]),
            'permissions' => $user->permissionSlugs(),
            'workspaces' => $user->workspaces()->map(fn (string $slug) => [
                'slug' => $slug,
                'name' => $names[$slug] ?? $slug,
            ]),
            'active_workspace' => $user->currentWorkspace(),
            // M4.6 (D-122): which optional features the screens may show. The API enforces each one itself.
            'features' => ['payments' => (bool) config('payments.user_features')],
        ];
    }
}
