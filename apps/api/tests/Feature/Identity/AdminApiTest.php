<?php

namespace Tests\Feature\Identity;

use App\Models\User;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Identity\Services\UserAdministration;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * IAZ administration endpoints: permissions, rank rules and audit trail.
 * These are security tests: each denial must hold server-side regardless of UI.
 */
class AdminApiTest extends IdentityTestCase
{
    // ---- Access to the admin area ----------------------------------------

    public function test_non_staff_roles_cannot_reach_any_admin_endpoint(): void
    {
        $target = $this->user('youth');

        foreach (['youth', 'employer', 'client', 'mentor', 'training_partner'] as $role) {
            $this->actingAs($this->user($role));
            $this->getJson('/api/v1/admin/users')->assertForbidden();
            $this->getJson("/api/v1/admin/users/{$target->id}")->assertForbidden();
            $this->postJson("/api/v1/admin/users/{$target->id}/suspend", ['reason' => 'test'])->assertForbidden();
            $this->putJson("/api/v1/admin/users/{$target->id}/roles", ['roles' => ['iaz_admin']])->assertForbidden();
            $this->getJson('/api/v1/admin/audit-logs')->assertForbidden();
        }

        $this->assertFalse($target->fresh()->isSuspended());
        $this->assertSame(['youth'], $target->fresh()->roles->pluck('slug')->all());
    }

    public function test_guests_and_unverified_staff_are_refused(): void
    {
        $this->getJson('/api/v1/admin/users')->assertUnauthorized();

        $staff = User::factory()->unverified()->withRoles('iaz_admin')->create();
        $this->actingAs($staff)->getJson('/api/v1/admin/users')->assertForbidden();
    }

    public function test_staff_can_view_users_and_audit_logs_but_not_change_anything(): void
    {
        $staff = $this->user('iaz_staff');
        $target = $this->user('youth');

        $this->actingAs($staff)->getJson('/api/v1/admin/users')->assertOk()->assertJsonStructure(['data', 'meta', 'links']);
        $this->getJson("/api/v1/admin/users/{$target->id}")->assertOk()
            ->assertJsonPath('data.can', ['suspend' => false, 'reactivate' => false, 'assign_roles' => false]);
        $this->getJson('/api/v1/admin/audit-logs')->assertOk();

        $this->postJson("/api/v1/admin/users/{$target->id}/suspend", ['reason' => 'test'])->assertForbidden();
        $this->putJson("/api/v1/admin/users/{$target->id}/roles", ['roles' => ['client']])->assertForbidden();
    }

    public function test_user_list_can_be_searched_and_filtered(): void
    {
        $admin = $this->user('iaz_admin');
        User::factory()->withRoles('mentor')->create(['first_name' => 'Mutale', 'last_name' => 'Banda', 'email' => 'mutale@example.org']);
        User::factory()->suspended()->withRoles('youth')->create(['email' => 'suspended@example.org']);

        $this->actingAs($admin);
        $this->getJson('/api/v1/admin/users?search=mutale%20b')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.email', 'mutale@example.org');
        $this->getJson('/api/v1/admin/users?role=mentor')->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/admin/users?status=suspended')->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/admin/users?search=%25')->assertJsonCount(0, 'data'); // % is literal
        $this->getJson('/api/v1/admin/users?status=deleted')->assertJsonValidationErrors('status');
    }

    public function test_invalid_or_unknown_user_ids_return_404_not_500(): void
    {
        $this->actingAs($this->user('iaz_admin'));
        $this->getJson('/api/v1/admin/users/not-a-uuid')->assertNotFound();
        $this->getJson('/api/v1/admin/users/'.Str::uuid())->assertNotFound();
    }

    // ---- Suspension ------------------------------------------------------

    public function test_admin_can_suspend_and_reactivate_a_lower_ranked_user(): void
    {
        $admin = $this->user('iaz_admin');
        $target = $this->user('youth');

        $this->actingAs($admin)->postJson("/api/v1/admin/users/{$target->id}/suspend", ['reason' => 'Reported spam'])
            ->assertOk()->assertJsonPath('data.status', 'suspended');

        $log = AuditLog::where('action', 'admin.user_suspended')->sole();
        $this->assertSame([$admin->id, $target->id, 'Reported spam'], [$log->actor_id, $log->subject_id, $log->metadata['reason']]);

        $this->postJson("/api/v1/admin/users/{$target->id}/reactivate")->assertOk()->assertJsonPath('data.status', 'active');
        $this->assertTrue(AuditLog::where('action', 'admin.user_reactivated')->exists());
    }

    public function test_suspension_requires_a_reason(): void
    {
        $target = $this->user('youth');
        $this->actingAs($this->user('iaz_admin'))
            ->postJson("/api/v1/admin/users/{$target->id}/suspend", [])
            ->assertJsonValidationErrors('reason');
    }

    public function test_nobody_can_suspend_themselves_or_an_equal_or_higher_rank(): void
    {
        $admin = $this->user('iaz_admin');
        $otherAdmin = $this->user('iaz_admin');
        $super = $this->user('super_admin');

        $this->actingAs($admin);
        $this->postJson("/api/v1/admin/users/{$admin->id}/suspend", ['reason' => 'self'])->assertForbidden();
        $this->postJson("/api/v1/admin/users/{$otherAdmin->id}/suspend", ['reason' => 'peer'])->assertForbidden();
        $this->postJson("/api/v1/admin/users/{$super->id}/suspend", ['reason' => 'up'])->assertForbidden();

        $this->assertFalse($otherAdmin->fresh()->isSuspended());
        $this->assertFalse($super->fresh()->isSuspended());
    }

    public function test_a_super_admin_may_manage_another_super_admin(): void
    {
        $superA = $this->user('super_admin');
        $superB = $this->user('super_admin');

        $this->actingAs($superA)->postJson("/api/v1/admin/users/{$superB->id}/suspend", ['reason' => 'Handover'])->assertOk();
        $this->assertTrue($superB->fresh()->isSuspended());
    }

    /**
     * Defence in depth: through the API this cannot be reached (acting on a
     * super admin needs a second active one), so the service is tested directly.
     */
    public function test_the_last_active_super_admin_can_never_be_suspended_or_demoted(): void
    {
        $only = $this->user('super_admin');
        $actor = $this->user('iaz_admin');
        $suspendedSuper = User::factory()->suspended()->withRoles('super_admin')->create();
        $service = app(UserAdministration::class);

        foreach ([
            fn () => $service->suspend($actor, $only, 'test'),
            fn () => $service->setRoles($suspendedSuper, $only, []),
        ] as $attempt) {
            try {
                $attempt();
                $this->fail('The last active super admin was removed');
            } catch (ValidationException $e) {
                $this->assertStringContainsString('last active super administrator', $e->getMessage());
            }
        }

        $this->assertFalse($only->fresh()->isSuspended());
        $this->assertTrue($only->fresh()->hasRole('super_admin'));
    }

    // ---- Roles ------------------------------------------------------------

    public function test_admin_can_grant_and_remove_non_staff_roles_with_an_audit_trail(): void
    {
        $admin = $this->user('iaz_admin');
        $target = $this->user('youth');

        $this->actingAs($admin)->putJson("/api/v1/admin/users/{$target->id}/roles", ['roles' => ['youth', 'employer', 'mentor']])
            ->assertOk();
        $this->assertEqualsCanonicalizing(['employer', 'mentor', 'youth'], $target->fresh()->roles->pluck('slug')->all());

        $log = AuditLog::where('action', 'admin.roles_changed')->sole();
        $this->assertSame(['roles' => ['youth']], $log->before);
        $this->assertSame(['employer', 'mentor'], $log->metadata['added']);

        $pivot = $target->fresh()->roles->firstWhere('slug', 'employer')->pivot;
        $this->assertSame($admin->id, $pivot->assigned_by);
        $this->assertNull($target->fresh()->roles->firstWhere('slug', 'youth')->pivot->assigned_by, 'Kept roles keep their original assignment');
    }

    public function test_admin_cannot_grant_or_remove_staff_level_roles(): void
    {
        $admin = $this->user('iaz_admin');
        $target = $this->user('youth');
        $staff = $this->user('iaz_staff');

        $this->actingAs($admin);
        foreach (['iaz_staff', 'iaz_admin', 'super_admin'] as $role) {
            $this->putJson("/api/v1/admin/users/{$target->id}/roles", ['roles' => ['youth', $role]])
                ->assertUnprocessable()->assertJsonValidationErrors('roles');
        }
        // An admin outranks staff, so may give a staff member a non-staff role...
        $this->putJson("/api/v1/admin/users/{$staff->id}/roles", ['roles' => ['iaz_staff', 'client']])->assertOk();
        // ...but may not remove the staff role or promote them.
        $this->putJson("/api/v1/admin/users/{$staff->id}/roles", ['roles' => ['client']])->assertUnprocessable();
        $this->putJson("/api/v1/admin/users/{$staff->id}/roles", ['roles' => ['iaz_admin']])->assertUnprocessable();

        $this->assertSame(['youth'], $target->fresh()->roles->pluck('slug')->all());
    }

    public function test_users_cannot_change_their_own_roles(): void
    {
        $admin = $this->user('iaz_admin');
        $super = $this->user('super_admin');

        $this->actingAs($admin)->putJson("/api/v1/admin/users/{$admin->id}/roles", ['roles' => ['iaz_admin', 'mentor']])->assertForbidden();
        $this->actingAs($super)->putJson("/api/v1/admin/users/{$super->id}/roles", ['roles' => []])->assertForbidden();
    }

    public function test_super_admin_can_grant_staff_and_admin_roles(): void
    {
        $super = $this->user('super_admin');
        $target = $this->user('youth');

        $this->actingAs($super)->putJson("/api/v1/admin/users/{$target->id}/roles", ['roles' => ['youth', 'iaz_admin']])->assertOk();

        $this->assertTrue($target->fresh()->hasPermission('users.manage'));
    }

    public function test_role_list_says_which_roles_the_actor_may_assign(): void
    {
        $roles = $this->actingAs($this->user('iaz_admin'))->getJson('/api/v1/admin/roles')->assertOk()->json('data');
        $assignable = collect($roles)->where('assignable', true)->pluck('slug')->sort()->values()->all();

        $this->assertSame(['client', 'employer', 'mentor', 'training_partner', 'youth'], $assignable); // staff roles: super admin only
    }

    public function test_unknown_roles_are_rejected(): void
    {
        $target = $this->user('youth');
        $this->actingAs($this->user('super_admin'))
            ->putJson("/api/v1/admin/users/{$target->id}/roles", ['roles' => ['owner']])
            ->assertJsonValidationErrors('roles.0');
    }

    // ---- Audit log --------------------------------------------------------

    public function test_audit_log_lists_entries_newest_first_with_filters(): void
    {
        $staff = $this->user('iaz_staff');
        $target = $this->user('youth');
        $this->postJson('/api/v1/auth/login', ['email' => $target->email, 'password' => 'password']);
        $this->freshRequestGuards();

        $this->actingAs($staff);
        $entries = $this->getJson('/api/v1/admin/audit-logs?action=auth.')->assertOk()->json('data');

        $this->assertNotEmpty($entries);
        $this->assertTrue(collect($entries)->every(fn ($e) => str_starts_with($e['action'], 'auth.')));
        $this->assertSame($target->email, $entries[0]['actor']['email']);
        $this->getJson("/api/v1/admin/audit-logs?subject_id={$target->id}")->assertOk();
        $this->getJson('/api/v1/admin/audit-logs?actor_id=nope')->assertJsonValidationErrors('actor_id');
    }
}
