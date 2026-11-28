<?php

namespace App\Modules\Identity\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Identity\Http\Resources\AdminUserResource;
use App\Modules\Identity\Models\Role;
use App\Modules\Identity\Policies\UserPolicy;
use App\Modules\Identity\Services\UserAdministration;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * IAZ user management. Every action is authorised server-side by UserPolicy
 * (and the `can:` route middleware); the UI only mirrors those rules.
 */
class UserController extends Controller
{
    public function __construct(private readonly UserAdministration $admin) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', User::class);

        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'role' => ['nullable', 'string', Rule::exists('roles', 'slug')],
            'status' => ['nullable', Rule::in([User::STATUS_ACTIVE, User::STATUS_SUSPENDED])],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $users = User::query()
            ->with('roles.permissions')
            ->when($filters['search'] ?? null, function ($q, string $search) {
                $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], mb_strtolower($search)).'%';
                $q->where(fn ($w) => $w
                    ->whereRaw('lower(email) like ?', [$like])
                    ->orWhereRaw("lower(first_name || ' ' || last_name) like ?", [$like]));
            })
            ->when($filters['role'] ?? null, fn ($q, string $role) => $q->whereHas('roles', fn ($r) => $r->where('slug', $role)))
            ->when($filters['status'] ?? null, fn ($q, string $status) => $q->where('status', $status))
            ->orderByDesc('created_at')
            ->orderBy('id')
            ->paginate(25)
            ->withQueryString();

        return AdminUserResource::collection($users);
    }

    public function show(User $user): AdminUserResource
    {
        Gate::authorize('view', $user);

        return new AdminUserResource($user->load('roles.permissions'));
    }

    public function suspend(Request $request, User $user): AdminUserResource
    {
        Gate::authorize('suspend', $user);
        $data = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:500']]);

        return new AdminUserResource($this->admin->suspend($request->user(), $user, $data['reason']));
    }

    public function reactivate(Request $request, User $user): AdminUserResource
    {
        Gate::authorize('reactivate', $user);

        return new AdminUserResource($this->admin->reactivate($request->user(), $user));
    }

    public function updateRoles(Request $request, User $user): AdminUserResource
    {
        Gate::authorize('assignRoles', $user);
        $data = $request->validate([
            'roles' => ['present', 'array', 'max:10'],
            'roles.*' => ['string', 'distinct', Rule::exists('roles', 'slug')],
        ]);

        return new AdminUserResource($this->admin->setRoles($request->user(), $user, $data['roles']));
    }

    /** Roles, with whether the current administrator may grant each one. */
    public function roles(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', User::class);
        $actor = $request->user();

        return response()->json([
            'data' => Role::orderBy('rank')->orderBy('slug')->get()->map(fn (Role $role) => [
                'slug' => $role->slug,
                'name' => $role->name,
                'description' => $role->description,
                'workspace' => $role->workspace,
                'assignable' => $actor->hasPermission('roles.assign') && UserPolicy::canGrant($actor, $role),
            ]),
        ]);
    }
}
