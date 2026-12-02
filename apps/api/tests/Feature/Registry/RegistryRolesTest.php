<?php

namespace Tests\Feature\Registry;

use App\Modules\Audit\Models\AuditLog;
use App\Modules\Identity\Models\Role;
use Database\Seeders\RbacSeeder;
use Tests\Feature\Identity\IdentityTestCase;

/**
 * M2 Stage 8.1 (D-089, D-091, D-098): registry roles, least privilege, assignment by a super
 * administrator only, and an audit entry for every change to roles or permissions.
 */
class RegistryRolesTest extends IdentityTestCase
{
    private const REGISTRY_PERMISSIONS = ['talent.registry.view', 'talent.registry.documents.view', 'registry.audit.view'];

    public function test_the_registry_roles_hold_exactly_their_permissions_and_no_other_role_holds_them(): void
    {
        $perms = fn (string $slug) => Role::where('slug', $slug)->sole()->permissions->pluck('slug')->sort()->values()->all();

        $this->assertSame('Registry Officer', Role::where('slug', 'registry_officer')->value('name'));
        $this->assertSame('Verification Officer', Role::where('slug', 'verification_officer')->value('name'));
        $this->assertSame(['talent.registry.view', 'workspace.admin.access'], $perms('registry_officer'));
        $this->assertSame(['talent.registry.documents.view', 'talent.registry.view', 'workspace.admin.access'], $perms('verification_officer'));

        foreach (Role::with('permissions')->get() as $role) {
            $held = array_values(array_intersect(self::REGISTRY_PERMISSIONS, $role->permissions->pluck('slug')->all()));
            $expected = match ($role->slug) {
                'registry_officer' => ['talent.registry.view'],
                'verification_officer' => ['talent.registry.view', 'talent.registry.documents.view'],
                'super_admin' => ['registry.audit.view'], // sees the log, but cannot search or open profiles
                default => [],
            };
            $this->assertSame($expected, $held, "{$role->slug} holds the wrong registry permissions");
        }
        foreach (['registry_officer', 'verification_officer'] as $slug) {
            $role = Role::where('slug', $slug)->sole();
            $this->assertTrue($role->isStaff());
            $this->assertFalse($role->self_registrable || $role->requestable, 'Registry roles can only be assigned');
            $this->assertStringNotContainsString('IAZ', $role->name.$role->description, 'Neutral role wording (D-089)');
        }
    }

    public function test_only_a_super_administrator_assigns_registry_roles_and_never_to_themselves(): void
    {
        $target = $this->user('youth');
        $admin = $this->user('iaz_admin');
        foreach (['registry_officer', 'verification_officer'] as $role) {
            $this->actingAs($admin)->putJson("/api/v1/admin/users/{$target->id}/roles", ['roles' => ['youth', $role]])
                ->assertUnprocessable()->assertJsonValidationErrors('roles');
        }
        $this->actingAs($this->user('iaz_staff'))->putJson("/api/v1/admin/users/{$target->id}/roles", ['roles' => ['youth', 'registry_officer']])->assertForbidden();

        $super = $this->user('super_admin');
        $this->actingAs($super)->putJson("/api/v1/admin/users/{$super->id}/roles", ['roles' => ['super_admin', 'verification_officer']])->assertForbidden();
        $this->assertFalse($super->fresh()->hasPermission('talent.registry.view'));

        $this->actingAs($super)->putJson("/api/v1/admin/users/{$target->id}/roles", ['roles' => ['youth', 'verification_officer']])->assertOk();
        $this->assertTrue($target->fresh()->hasPermission('talent.registry.documents.view'));
        $this->assertSame(['verification_officer'], AuditLog::where('action', 'admin.roles_changed')->where('subject_id', $target->id)->sole()->metadata['added']);

        $assignable = collect($this->actingAs($admin)->getJson('/api/v1/admin/roles')->json('data'))->where('assignable', true)->pluck('slug');
        $this->assertNotContains('registry_officer', $assignable);
    }

    public function test_a_role_sync_that_changes_permissions_is_audited_and_an_unchanged_sync_is_not(): void
    {
        $synced = fn () => AuditLog::where('action', 'rbac.synced');
        $base = $synced()->count(); // the test database's own first seed is recorded too
        $this->seed(RbacSeeder::class);
        $this->assertSame($base, $synced()->count(), 'Nothing changed, nothing recorded');
        $latest = fn () => $synced()->latest('created_at')->latest('id')->first()->metadata;

        config()->set('rbac.permissions', config('rbac.permissions') + ['registry.test' => 'Temporary test permission']);
        config()->set('rbac.roles.registry_officer.permissions', ['workspace.admin.access', 'talent.registry.view', 'registry.test']);
        $this->seed(RbacSeeder::class);
        $this->assertEquals([
            'permissions_added' => ['registry.test'],
            'role_permissions' => ['registry_officer' => ['added' => ['registry.test']]],
        ], $latest());
        $this->assertSame($base + 1, $synced()->count());

        config()->set('rbac.roles.registry_officer.permissions', ['workspace.admin.access', 'talent.registry.view']);
        $permissions = config('rbac.permissions');
        unset($permissions['registry.test']);
        config()->set('rbac.permissions', $permissions);
        $this->seed(RbacSeeder::class);
        $this->assertEquals(
            ['permissions_removed' => ['registry.test'], 'role_permissions' => ['registry_officer' => ['removed' => ['registry.test']]]],
            $latest(),
        );
    }
}
