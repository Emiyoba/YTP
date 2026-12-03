<?php

namespace Tests\Feature\Identity;

use App\Models\User;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Identity\Models\Role;
use App\Modules\Identity\Models\RoleRequest;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * D-030: Employer, Mentor and Training Partner are obtained only through a
 * request approved by an IAZ administrator. Pending requests grant nothing.
 */
class RoleRequestTest extends IdentityTestCase
{
    /** @return array<string, array{string}> */
    public static function approvalRoles(): array
    {
        return ['employer' => ['employer'], 'mentor' => ['mentor'], 'training partner' => ['training_partner']];
    }

    private function requestFor(User $user, string $role): RoleRequest
    {
        return RoleRequest::create(['user_id' => $user->id, 'role_id' => Role::where('slug', $role)->value('id')]);
    }

    // ---- Registration ------------------------------------------------------

    #[DataProvider('approvalRoles')]
    public function test_registration_turns_an_approval_role_into_a_pending_request_without_access(string $role): void
    {
        $this->postJson('/api/v1/auth/register', $this->registrationData([
            'account_types' => ['youth'],
            'requested_roles' => [$role],
        ]))->assertCreated()
            ->assertJsonPath('user.workspaces', [['slug' => 'talent', 'name' => 'Talent']])
            ->assertJsonPath('user.permissions', ['talent.profile.manage', 'workspace.talent.access']);

        $user = User::where('email', 'chanda@example.org')->sole();
        $this->assertFalse($user->hasRole($role));
        $this->assertSame(RoleRequest::PENDING, RoleRequest::where('user_id', $user->id)->sole()->status);
        $this->assertTrue(AuditLog::where('action', 'role_request.submitted')->where('actor_id', $user->id)->exists());
    }

    public function test_an_applicant_for_approval_roles_only_gets_an_account_with_no_workspace(): void
    {
        $this->postJson('/api/v1/auth/register', $this->registrationData([
            'account_types' => [],
            'requested_roles' => ['employer', 'training_partner'],
        ]))->assertCreated()
            ->assertJsonPath('user.roles', [])
            ->assertJsonPath('user.workspaces', [])
            ->assertJsonPath('user.permissions', [])
            ->assertJsonPath('user.active_workspace', null);

        $this->assertSame(2, RoleRequest::where('status', RoleRequest::PENDING)->count());
    }

    public function test_registration_needs_at_least_one_account_type_and_rejects_misplaced_roles(): void
    {
        $this->postJson('/api/v1/auth/register', $this->registrationData(['account_types' => [], 'requested_roles' => []]))
            ->assertJsonValidationErrors('account_types');

        // Immediate roles cannot be "requested", staff roles cannot be either.
        foreach (['youth', 'client', 'iaz_staff', 'iaz_admin', 'super_admin'] as $role) {
            $this->resetRateLimits();
            $this->postJson('/api/v1/auth/register', $this->registrationData(['requested_roles' => [$role]]))
                ->assertJsonValidationErrors('requested_roles.0');
        }

        $this->assertSame(0, User::count());
    }

    // ---- Direct API attempts by the user -----------------------------------

    #[DataProvider('approvalRoles')]
    public function test_a_user_cannot_obtain_an_approval_role_by_any_self_service_endpoint(string $role): void
    {
        $user = $this->user('youth');
        $workspace = Role::where('slug', $role)->value('workspace');
        $this->actingAs($user);

        $this->putJson('/api/v1/me/workspace', ['workspace' => $workspace])->assertJsonValidationErrors('workspace');
        $this->putJson("/api/v1/admin/users/{$user->id}/roles", ['roles' => ['youth', $role]])->assertForbidden();
        $this->patchJson('/api/v1/me/profile', ['first_name' => 'A', 'last_name' => 'B', 'roles' => [$role], 'account_types' => [$role]])->assertOk();

        $this->postJson('/api/v1/me/role-requests', ['role' => $role])->assertCreated()->assertJsonPath('data.status', 'pending');

        $fresh = $user->fresh();
        $this->assertFalse($fresh->hasRole($role));
        $this->assertFalse($fresh->hasPermission("workspace.{$workspace}.access"));
        $this->actingAsFresh($fresh)->getJson('/api/v1/me')->assertJsonPath('user.workspaces', [['slug' => 'talent', 'name' => 'Talent']]);
    }

    public function test_requests_are_limited_to_requestable_roles_not_held_and_not_already_pending(): void
    {
        $user = $this->user('youth', 'mentor');
        $this->actingAs($user);

        foreach (['youth', 'client', 'iaz_staff', 'iaz_admin', 'super_admin', 'unknown'] as $role) {
            $this->resetRateLimits();
            $this->postJson('/api/v1/me/role-requests', ['role' => $role])->assertJsonValidationErrors('role');
        }
        $this->postJson('/api/v1/me/role-requests', ['role' => 'mentor'])->assertJsonValidationErrors('role'); // already held

        $this->postJson('/api/v1/me/role-requests', ['role' => 'employer', 'message' => 'We run a small NGO.'])->assertCreated();
        $this->postJson('/api/v1/me/role-requests', ['role' => 'employer'])->assertJsonValidationErrors('role'); // pending

        $this->getJson('/api/v1/me/role-requests')->assertOk()
            ->assertJsonPath('data.0.role.slug', 'employer')
            ->assertJsonPath('data.0.message', 'We run a small NGO.')
            ->assertJsonPath('requestable', [[
                'slug' => 'training_partner',
                'name' => 'Training Partner',
                'description' => 'Organisation offering training and learning resources',
            ]]);
    }

    public function test_the_database_allows_only_one_pending_request_per_user_and_role(): void
    {
        $user = $this->user('youth');
        $this->requestFor($user, 'mentor');

        $this->expectException(QueryException::class);
        DB::transaction(fn () => $this->requestFor($user, 'mentor'));
    }

    public function test_unverified_users_and_guests_cannot_submit_requests(): void
    {
        $this->postJson('/api/v1/me/role-requests', ['role' => 'mentor'])->assertUnauthorized();

        $this->actingAs(User::factory()->unverified()->withRoles('youth')->create())
            ->postJson('/api/v1/me/role-requests', ['role' => 'mentor'])->assertForbidden();
    }

    // ---- Review by IAZ ------------------------------------------------------

    #[DataProvider('approvalRoles')]
    public function test_an_iaz_admin_approval_grants_the_role_and_workspace(string $role): void
    {
        $applicant = $this->user('youth');
        $request = $this->requestFor($applicant, $role);
        $admin = $this->user('iaz_admin');

        $this->actingAs($admin)->getJson('/api/v1/admin/role-requests')->assertOk()
            ->assertJsonPath('data.0.id', $request->id)
            ->assertJsonPath('data.0.user.email', $applicant->email);

        $this->postJson("/api/v1/admin/role-requests/{$request->id}/approve", ['note' => 'Verified'])
            ->assertOk()->assertJsonPath('data.status', 'approved');

        $fresh = $applicant->fresh();
        $this->assertTrue($fresh->hasRole($role));
        $workspace = Role::where('slug', $role)->value('workspace');
        $this->assertSame(['talent', $workspace], $fresh->workspaces()->all()); // multi-role kept
        $this->assertSame($admin->id, $fresh->roles->firstWhere('slug', $role)->pivot->assigned_by);

        $log = AuditLog::where('action', 'admin.role_request_approved')->sole();
        $this->assertSame([$admin->id, $applicant->id, $role], [$log->actor_id, $log->subject_id, $log->metadata['role']]);
    }

    public function test_a_super_admin_can_also_approve(): void
    {
        $request = $this->requestFor($this->user('youth'), 'training_partner');

        $this->actingAs($this->user('super_admin'))
            ->postJson("/api/v1/admin/role-requests/{$request->id}/approve")->assertOk();
    }

    public function test_rejection_needs_a_reason_and_grants_nothing(): void
    {
        $applicant = $this->user('client');
        $request = $this->requestFor($applicant, 'employer');
        $this->actingAs($this->user('iaz_admin'));

        $this->postJson("/api/v1/admin/role-requests/{$request->id}/reject", [])->assertJsonValidationErrors('note');
        $this->postJson("/api/v1/admin/role-requests/{$request->id}/reject", ['note' => 'Organisation not verified'])
            ->assertOk()->assertJsonPath('data.status', 'rejected');

        $this->assertFalse($applicant->fresh()->hasRole('employer'));
        $this->assertTrue(AuditLog::where('action', 'admin.role_request_rejected')->exists());

        // The applicant sees the decision and may apply again.
        $this->actingAsFresh($applicant)->getJson('/api/v1/me/role-requests')
            ->assertJsonPath('data.0.status', 'rejected')
            ->assertJsonPath('data.0.review_note', 'Organisation not verified');
        $this->postJson('/api/v1/me/role-requests', ['role' => 'employer'])->assertCreated();
    }

    public function test_a_request_can_be_reviewed_only_once(): void
    {
        $request = $this->requestFor($this->user('youth'), 'mentor');
        $this->actingAs($this->user('iaz_admin'));

        $this->postJson("/api/v1/admin/role-requests/{$request->id}/approve")->assertOk();
        $this->postJson("/api/v1/admin/role-requests/{$request->id}/reject", ['note' => 'Changed my mind'])
            ->assertJsonValidationErrors('request');
        $this->postJson("/api/v1/admin/role-requests/{$request->id}/approve")->assertJsonValidationErrors('request');
    }

    public function test_only_reviewers_review_and_never_their_own_or_higher_ranked_requests(): void
    {
        $request = $this->requestFor($this->user('youth'), 'mentor');

        foreach (['youth', 'employer', 'client', 'mentor', 'training_partner', 'iaz_catalogue_editor', 'registry_officer'] as $role) {
            $this->actingAs($this->user($role));
            $this->getJson('/api/v1/admin/role-requests')->assertForbidden();
            $this->postJson("/api/v1/admin/role-requests/{$request->id}/approve")->assertForbidden();
        }

        // D-102 item D8: YTP Staff reviews role requests, but never their own or a peer's.
        $staff = $this->user('iaz_staff');
        $ownStaff = $this->requestFor($staff, 'mentor');
        $peerStaff = $this->requestFor($this->user('iaz_staff'), 'mentor');
        $this->actingAs($staff);
        $this->getJson('/api/v1/admin/role-requests')->assertOk();
        $this->postJson("/api/v1/admin/role-requests/{$ownStaff->id}/approve")->assertForbidden();
        $this->postJson("/api/v1/admin/role-requests/{$peerStaff->id}/approve")->assertForbidden();

        // An admin's own request, and a peer admin's, cannot be approved by that admin.
        $admin = $this->user('iaz_admin');
        $own = $this->requestFor($admin, 'mentor');
        $peer = $this->requestFor($this->user('iaz_admin'), 'mentor');
        $this->actingAs($admin);
        $this->postJson("/api/v1/admin/role-requests/{$own->id}/approve")->assertForbidden();
        $this->postJson("/api/v1/admin/role-requests/{$peer->id}/approve")->assertForbidden();

        $this->assertSame(5, RoleRequest::where('status', RoleRequest::PENDING)->count());
    }

    public function test_unknown_or_malformed_request_ids_return_404(): void
    {
        $this->actingAs($this->user('iaz_admin'));
        $this->postJson('/api/v1/admin/role-requests/not-a-uuid/approve')->assertNotFound();
        $this->postJson('/api/v1/admin/role-requests/'.Str::uuid().'/approve')->assertNotFound();
    }
}
