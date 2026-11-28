<?php

namespace App\Modules\Identity\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Identity\Http\Resources\RoleRequestResource;
use App\Modules\Identity\Models\Role;
use App\Modules\Identity\Models\RoleRequest;
use App\Modules\Identity\Services\RoleRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

/**
 * Role requests: the signed-in user's own (me/role-requests) and the IAZ
 * review queue (admin/role-requests, `role_requests.review`).
 */
class RoleRequestController extends Controller
{
    public function __construct(private readonly RoleRequests $requests) {}

    /** The user's requests, plus the roles they may still request. */
    public function mine(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $own = RoleRequest::with('role')->where('user_id', $user->id)->latest()->get();

        $held = $user->roles->pluck('id');
        $pending = $own->where('status', RoleRequest::PENDING)->pluck('role_id');
        $available = Role::where('requestable', true)
            ->whereNotIn('id', $held->merge($pending))
            ->orderBy('name')
            ->get(['slug', 'name', 'description']);

        return response()->json([
            'data' => RoleRequestResource::collection($own),
            'requestable' => $available->map(fn (Role $r) => $r->only(['slug', 'name', 'description'])),
        ]);
    }

    public function submit(Request $request): JsonResponse
    {
        $data = $request->validate([
            'role' => ['required', 'string', Rule::exists('roles', 'slug')->where('requestable', true)],
            'message' => ['nullable', 'string', 'max:1000'],
        ], ['role.exists' => 'This role cannot be requested.']);

        $role = Role::where('slug', $data['role'])->firstOrFail();
        $created = $this->requests->submit($request->user(), $role, $data['message'] ?? null);

        return (new RoleRequestResource($created->load('role')))->response()->setStatusCode(201);
    }

    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'status' => ['nullable', Rule::in([RoleRequest::PENDING, RoleRequest::APPROVED, RoleRequest::REJECTED])],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $requests = RoleRequest::with(['role', 'user', 'reviewer'])
            ->where('status', $filters['status'] ?? RoleRequest::PENDING)
            ->orderBy('created_at')
            ->orderBy('id')
            ->paginate(25)
            ->withQueryString();

        return RoleRequestResource::collection($requests);
    }

    public function approve(Request $request, RoleRequest $roleRequest): RoleRequestResource
    {
        $data = $request->validate(['note' => ['nullable', 'string', 'max:1000']]);

        return new RoleRequestResource(
            $this->requests->approve($request->user(), $roleRequest, $data['note'] ?? null)->load(['role', 'user', 'reviewer']),
        );
    }

    public function reject(Request $request, RoleRequest $roleRequest): RoleRequestResource
    {
        $data = $request->validate(['note' => ['required', 'string', 'min:3', 'max:1000']]);

        return new RoleRequestResource(
            $this->requests->reject($request->user(), $roleRequest, $data['note'])->load(['role', 'user', 'reviewer']),
        );
    }
}
