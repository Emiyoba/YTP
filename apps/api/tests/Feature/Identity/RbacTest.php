<?php

namespace Tests\Feature\Identity;

use App\Models\User;
use App\Modules\Identity\Models\Permission;
use App\Modules\Identity\Models\Role;
use Database\Seeders\RbacSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Tests\TestCase;

class RbacTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeder_creates_every_configured_role_and_permission_idempotently(): void
    {
        $this->seed(RbacSeeder::class); // second run

        $this->assertSame(count(config('rbac.roles')), Role::count());
        $this->assertSame(count(config('rbac.permissions')), Permission::count());
        $this->assertEqualsCanonicalizing(
            ['workspace.admin.access', 'users.view', 'audit.view', 'role_requests.review', 'organisations.verify', 'mentorship.monitor', 'learning.monitor'],
            Role::where('slug', 'iaz_staff')->first()->permissions->pluck('slug')->all(),
        );
    }

    public function test_only_youth_and_client_are_self_registrable(): void
    {
        $this->assertEqualsCanonicalizing(['youth', 'client'], Role::where('self_registrable', true)->pluck('slug')->all());
    }

    public function test_employer_mentor_and_training_partner_are_requestable_and_staff_roles_are_neither(): void
    {
        $this->assertEqualsCanonicalizing(
            ['employer', 'mentor', 'training_partner'],
            Role::where('requestable', true)->pluck('slug')->all(),
        );
        $this->assertSame(0, Role::whereIn('slug', ['iaz_staff', 'iaz_admin', 'super_admin'])
            ->where(fn ($q) => $q->where('requestable', true)->orWhere('self_registrable', true))->count());
    }

    public function test_a_user_with_several_roles_gets_each_workspace_in_a_stable_order(): void
    {
        $user = User::factory()->withRoles('mentor', 'youth')->create();

        $this->assertSame(['talent', 'mentor'], $user->workspaces()->all());
        $this->assertTrue($user->hasRole('mentor'));
        $this->assertFalse($user->canAccessWorkspace('admin'));
    }

    public function test_current_workspace_falls_back_when_the_stored_one_is_no_longer_authorised(): void
    {
        $user = User::factory()->withRoles('youth')->create();
        $user->forceFill(['active_workspace' => 'admin'])->save();

        $this->assertSame('talent', $user->currentWorkspace());

        $none = User::factory()->create();
        $this->assertNull($none->currentWorkspace());
        $this->assertSame([], $none->workspaces()->all());
    }

    public function test_gates_follow_role_permissions(): void
    {
        $youth = User::factory()->withRoles('youth')->create();
        $staff = User::factory()->withRoles('iaz_staff')->create();
        $admin = User::factory()->withRoles('iaz_admin')->create();

        $this->assertFalse(Gate::forUser($youth)->allows('users.view'));
        $this->assertTrue(Gate::forUser($staff)->allows('users.view'));
        $this->assertFalse(Gate::forUser($staff)->allows('users.manage'));
        $this->assertTrue(Gate::forUser($admin)->allows('users.manage'));
        $this->assertTrue(Gate::forUser($admin)->allows('roles.assign'));
    }

    public function test_unknown_abilities_are_denied(): void
    {
        $admin = User::factory()->withRoles('super_admin')->create();

        $this->assertFalse(Gate::forUser($admin)->allows('payments.no_such_ability'));
    }

    public function test_highest_rank_reflects_the_most_privileged_role(): void
    {
        $this->assertSame(0, User::factory()->create()->highestRank());
        $this->assertSame(80, User::factory()->withRoles('youth', 'iaz_admin')->create()->highestRank());
    }

    public function test_emails_are_stored_lower_case_and_unique_regardless_of_case(): void
    {
        $user = User::factory()->create(['email' => '  Someone@Example.COM ']);
        $this->assertSame('someone@example.com', $user->email);

        $this->expectException(QueryException::class);
        DB::table('users')->insert([
            'id' => (string) Str::uuid(),
            'first_name' => 'A', 'last_name' => 'B',
            'email' => 'SOMEONE@example.com', 'password' => 'x',
        ]);
    }

    public function test_database_rejects_unknown_account_status(): void
    {
        $user = User::factory()->create();

        $this->expectException(QueryException::class);
        DB::table('users')->where('id', $user->id)->update(['status' => 'deleted']);
    }
}
