<?php

namespace App\Modules\Identity\Services;

use App\Models\User;
use App\Modules\Audit\AuditLogger;
use App\Modules\Identity\Models\Role;
use App\Modules\Identity\Models\RoleRequest;
use App\Modules\Identity\Policies\UserPolicy;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Requests for roles that need IAZ approval: Employer, Mentor, Training
 * Partner (D-030). Only approve() ever writes to role_user.
 */
class RoleRequests
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function submit(User $user, Role $role, ?string $message = null, string $via = 'account'): RoleRequest
    {
        if (! $role->requestable) {
            throw ValidationException::withMessages(['role' => 'This role cannot be requested.']);
        }
        if ($user->roles()->whereKey($role->id)->exists()) {
            throw ValidationException::withMessages(['role' => "You already have the {$role->name} role."]);
        }
        if (RoleRequest::where('user_id', $user->id)->where('role_id', $role->id)->where('status', RoleRequest::PENDING)->exists()) {
            throw ValidationException::withMessages(['role' => "Your request for the {$role->name} role is already waiting for review."]);
        }

        $request = RoleRequest::create([
            'user_id' => $user->id,
            'role_id' => $role->id,
            'message' => $message !== null && trim($message) !== '' ? trim($message) : null,
        ]);

        $this->audit->record('role_request.submitted', $user, $user, null, ['role' => $role->slug], ['request_id' => $request->id, 'via' => $via]);

        return $request;
    }

    public function approve(User $reviewer, RoleRequest $request, ?string $note = null): RoleRequest
    {
        return $this->review($reviewer, $request, RoleRequest::APPROVED, $note);
    }

    public function reject(User $reviewer, RoleRequest $request, string $note): RoleRequest
    {
        return $this->review($reviewer, $request, RoleRequest::REJECTED, $note);
    }

    private function review(User $reviewer, RoleRequest $request, string $decision, ?string $note): RoleRequest
    {
        return DB::transaction(function () use ($reviewer, $request, $decision, $note) {
            /** @var RoleRequest $request */
            $request = RoleRequest::whereKey($request->id)->lockForUpdate()->with(['role', 'user'])->firstOrFail();

            if (! (new UserPolicy)->reviewRoleRequest($reviewer, $request->user) || ! UserPolicy::canGrant($reviewer, $request->role)) {
                throw new AuthorizationException('You cannot review this request.');
            }
            if (! $request->isPending()) {
                throw ValidationException::withMessages(['request' => 'This request has already been reviewed.']);
            }

            if ($decision === RoleRequest::APPROVED && ! $request->user->roles()->whereKey($request->role_id)->exists()) {
                $request->user->roles()->attach($request->role_id, ['assigned_by' => $reviewer->id, 'assigned_at' => now()]);
            }

            $request->forceFill([
                'status' => $decision,
                'reviewed_by' => $reviewer->id,
                'reviewed_at' => now(),
                'review_note' => $note !== null && trim($note) !== '' ? trim($note) : null,
            ])->save();

            $this->audit->record(
                $decision === RoleRequest::APPROVED ? 'admin.role_request_approved' : 'admin.role_request_rejected',
                $reviewer,
                $request->user,
                ['status' => RoleRequest::PENDING],
                ['status' => $decision],
                ['request_id' => $request->id, 'role' => $request->role->slug, 'note' => $request->review_note],
            );

            return $request;
        });
    }
}
