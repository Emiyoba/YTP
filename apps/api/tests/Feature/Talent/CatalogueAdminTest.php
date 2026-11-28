<?php

namespace Tests\Feature\Talent;

use App\Models\User;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Talent\Models\Skill;
use App\Modules\Talent\Models\SkillAlias;
use App\Modules\Talent\Models\SkillCategory;
use App\Modules\Talent\Models\TalentSkill;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;

/** Checkpoint 4.2: the IAZ Catalogue Editor role and catalogue administration (D-056, D-071). */
class CatalogueAdminTest extends TalentTestCase
{
    private function editor(): User
    {
        return $this->user('iaz_catalogue_editor');
    }

    private function category(string $slug = 'digital-ict'): string
    {
        return SkillCategory::where('slug', $slug)->value('id');
    }

    /** @return array<string, array{string}> */
    public static function managers(): array
    {
        return ['catalogue editor' => ['iaz_catalogue_editor'], 'IAZ administrator' => ['iaz_admin'], 'super administrator' => ['super_admin']];
    }

    #[DataProvider('managers')]
    public function test_catalogue_managers_can_use_every_catalogue_endpoint(string $role): void
    {
        $this->actingAs($this->user($role));
        $this->getJson('/api/v1/admin/skill-categories')->assertOk()->assertJsonCount(13, 'data');
        $this->getJson('/api/v1/admin/skills?search=excel')->assertOk()->assertJsonPath('data.0.name', 'Microsoft Excel');
        $this->getJson('/api/v1/admin/catalogue-terms?kind=skill')->assertOk()->assertJsonPath('threshold', 3);
    }

    public function test_everyone_else_is_refused(): void
    {
        $this->getJson('/api/v1/admin/skills')->assertUnauthorized();
        foreach (['youth', 'client', 'employer', 'mentor', 'training_partner', 'iaz_staff'] as $role) {
            $this->actingAsFresh($this->user($role));
            $this->getJson('/api/v1/admin/skills')->assertForbidden();
            $this->getJson('/api/v1/admin/catalogue-terms?kind=skill')->assertForbidden();
            $this->postJson('/api/v1/admin/skills', ['name' => 'Kapenta drying', 'skill_category_id' => $this->category(), 'skill_type' => 'technical'])->assertForbidden();
        }
        $this->actingAsFresh(User::factory()->suspended()->withRoles('iaz_catalogue_editor')->create());
        $this->getJson('/api/v1/admin/skills')->assertForbidden();
        $this->assertNull(Skill::where('name', 'Kapenta drying')->first());
    }

    public function test_the_catalogue_editor_has_no_access_to_users_profiles_documents_or_cvs(): void
    {
        $youth = $this->youth();
        $this->actingAs($youth)->postJson('/api/v1/me/talent/skills', ['custom_name' => 'Chitenge printing', 'proficiency' => 'advanced'])->assertCreated();

        $this->actingAsFresh($this->editor());
        foreach ([
            '/api/v1/admin/users', "/api/v1/admin/users/{$youth->id}", '/api/v1/admin/roles', '/api/v1/admin/audit-logs', '/api/v1/admin/role-requests',
            '/api/v1/me/talent-profile', '/api/v1/me/talent/skills', '/api/v1/me/talent/languages', '/api/v1/me/talent/education', '/api/v1/me/privacy',
        ] as $uri) {
            $this->getJson($uri)->assertForbidden();
        }
        $this->putJson("/api/v1/admin/users/{$youth->id}/roles", ['roles' => ['youth']])->assertForbidden();
        // Registry, document and CV endpoints do not exist yet; none are reachable through catalogue routes.
        $this->getJson("/api/v1/admin/skills/{$youth->id}")->assertNotFound();

        $this->assertSame(['workspace.admin.access', 'skills.catalogue.manage'], array_values(config('rbac.roles.iaz_catalogue_editor.permissions')));
    }

    public function test_only_a_super_administrator_can_assign_or_revoke_the_role_and_never_to_themselves(): void
    {
        $target = $this->user('iaz_staff');

        $this->actingAs($this->user('iaz_admin'));
        $byAdmin = $this->putJson("/api/v1/admin/users/{$target->id}/roles", ['roles' => ['iaz_staff', 'iaz_catalogue_editor']]);
        $this->assertContains($byAdmin->status(), [403, 422], 'an IAZ administrator cannot grant a staff-workspace role');
        $this->assertFalse($target->fresh()->hasRole('iaz_catalogue_editor'));
        $this->assertFalse(collect($this->getJson('/api/v1/admin/roles')->json('data'))->firstWhere('slug', 'iaz_catalogue_editor')['assignable']);

        $super = $this->user('super_admin');
        $this->actingAsFresh($super);
        $this->putJson("/api/v1/admin/users/{$target->id}/roles", ['roles' => ['iaz_staff', 'iaz_catalogue_editor']])->assertOk();
        $this->assertTrue($target->fresh()->hasRole('iaz_catalogue_editor'));
        $this->putJson("/api/v1/admin/users/{$target->id}/roles", ['roles' => ['iaz_staff']])->assertOk();
        $this->assertFalse($target->fresh()->hasRole('iaz_catalogue_editor'));
        $self = $this->putJson("/api/v1/admin/users/{$super->id}/roles", ['roles' => ['super_admin', 'iaz_catalogue_editor']]);
        $this->assertContains($self->status(), [403, 422], 'nobody changes their own roles');
        $this->assertFalse($super->fresh()->hasRole('iaz_catalogue_editor'));

        $editor = $this->editor();
        $this->actingAsFresh($editor);
        $this->putJson("/api/v1/admin/users/{$editor->id}/roles", ['roles' => ['iaz_catalogue_editor', 'iaz_admin']])->assertForbidden();
    }

    public function test_ordinary_users_cannot_obtain_the_role_by_themselves(): void
    {
        foreach (['youth', 'client', 'employer', 'iaz_staff'] as $role) {
            $user = $this->user($role);
            $this->actingAsFresh($user);
            $this->putJson("/api/v1/admin/users/{$user->id}/roles", ['roles' => [$role, 'iaz_catalogue_editor']])->assertForbidden();
            $this->postJson('/api/v1/me/role-requests', ['role' => 'iaz_catalogue_editor', 'reason' => 'I would like to edit the catalogue please.'])->assertUnprocessable();
            $this->assertFalse($user->fresh()->hasRole('iaz_catalogue_editor'), $role);
        }

        // Not obtainable at registration either (staff roles are never accepted).
        $this->freshRequestGuards();
        $this->flushSession();
        $this->postJson('/api/v1/auth/register', [
            'first_name' => 'Self', 'last_name' => 'Granted', 'email' => 'self-granted@example.org',
            'password' => 'a-Long-passphrase-2026', 'password_confirmation' => 'a-Long-passphrase-2026',
            'account_types' => ['iaz_catalogue_editor'], 'terms' => true,
        ])->assertUnprocessable();
        $this->assertNull(User::where('email', 'self-granted@example.org')->first());
    }

    public function test_the_stored_role_permissions_are_exactly_as_approved(): void
    {
        $perms = fn (string $slug) => DB::table('permissions')->join('permission_role', 'permissions.id', '=', 'permission_role.permission_id')
            ->join('roles', 'roles.id', '=', 'permission_role.role_id')->where('roles.slug', $slug)->orderBy('permissions.slug')->pluck('permissions.slug')->all();

        $this->assertSame(['skills.catalogue.manage', 'workspace.admin.access'], $perms('iaz_catalogue_editor'));
        $this->assertContains('skills.catalogue.manage', $perms('iaz_admin'));
        $this->assertContains('skills.catalogue.manage', $perms('super_admin'));
        $this->assertNotContains('skills.catalogue.manage', $perms('iaz_staff'));
        foreach (['youth', 'client', 'employer', 'mentor', 'training_partner'] as $role) {
            $this->assertNotContains('skills.catalogue.manage', $perms($role));
        }
    }

    public function test_categories_can_be_created_edited_and_retired_but_never_deleted(): void
    {
        $this->actingAs($this->editor());
        $id = $this->postJson('/api/v1/admin/skill-categories', ['name' => 'Mining services', 'description' => 'Support services for mines'])
            ->assertCreated()->assertJsonPath('data.slug', 'mining-services')->json('data.id');
        $this->postJson('/api/v1/admin/skill-categories', ['name' => 'Mining services', 'description' => 'Duplicate'])->assertUnprocessable();
        $this->patchJson("/api/v1/admin/skill-categories/{$id}", ['description' => 'Updated', 'status' => 'retired'])->assertOk()->assertJsonPath('data.status', 'retired');
        $this->patchJson("/api/v1/admin/skill-categories/{$id}", ['status' => 'deleted'])->assertUnprocessable();
        $this->deleteJson("/api/v1/admin/skill-categories/{$id}")->assertStatus(405);
        $this->assertSame(14, SkillCategory::count());

        // A retired category cannot receive new skills.
        $this->postJson('/api/v1/admin/skills', ['name' => 'Shaft sinking', 'skill_category_id' => $id, 'skill_type' => 'technical'])->assertUnprocessable()->assertJsonValidationErrors('skill_category_id');
    }

    public function test_skills_are_created_and_edited_without_duplicates(): void
    {
        $this->actingAs($this->editor());
        $res = $this->postJson('/api/v1/admin/skills', ['name' => 'Kapenta drying', 'skill_category_id' => $this->category('agriculture-environment'), 'skill_type' => 'technical'])
            ->assertCreated()->assertJsonPath('data.slug', 'kapenta-drying')->assertJsonPath('data.status', 'active')->assertJsonPath('data.source', 'iaz');
        $id = $res->json('data.id');

        foreach (['  KAPENTA   drying ', 'MS Excel', 'Python'] as $taken) {
            $this->postJson('/api/v1/admin/skills', ['name' => $taken, 'skill_category_id' => $this->category(), 'skill_type' => 'technical'])
                ->assertUnprocessable()->assertJsonValidationErrors('name');
        }
        $this->postJson('/api/v1/admin/skills', ['name' => 'X', 'skill_category_id' => $this->category(), 'skill_type' => 'soft'])->assertUnprocessable()->assertJsonValidationErrors('skill_type');
        $this->postJson('/api/v1/admin/skills', ['name' => 'Y', 'skill_category_id' => $this->category(), 'skill_type' => 'technical', 'status' => 'retired'])->assertUnprocessable();

        $this->patchJson("/api/v1/admin/skills/{$id}", ['name' => 'Kapenta fish drying', 'description' => 'Sun-drying small fish'])->assertOk()
            ->assertJsonPath('data.name', 'Kapenta fish drying')->assertJsonPath('data.slug', 'kapenta-drying');
        $this->patchJson("/api/v1/admin/skills/{$id}", ['name' => 'Microsoft Word'])->assertUnprocessable()->assertJsonValidationErrors('name');
        $this->patchJson("/api/v1/admin/skills/{$id}", ['slug' => 'changed'])->assertOk()->assertJsonPath('data.slug', 'kapenta-drying');
    }

    public function test_aliases_are_added_and_removed_without_collisions(): void
    {
        $this->actingAs($this->editor());
        $excel = Skill::where('slug', 'microsoft-excel')->firstOrFail();
        $this->postJson("/api/v1/admin/skills/{$excel->id}/aliases", ['alias' => 'Excel spreadsheets'])->assertCreated();
        foreach (['excel  SPREADSHEETS', 'Python', 'HTML'] as $taken) {
            $this->postJson("/api/v1/admin/skills/{$excel->id}/aliases", ['alias' => $taken])->assertUnprocessable()->assertJsonValidationErrors('alias');
        }
        $alias = SkillAlias::where('alias', 'Excel spreadsheets')->firstOrFail();
        $python = Skill::where('slug', 'python')->firstOrFail();
        $this->deleteJson("/api/v1/admin/skills/{$python->id}/aliases/{$alias->id}")->assertNotFound();
        $this->deleteJson("/api/v1/admin/skills/{$excel->id}/aliases/{$alias->id}")->assertNoContent();
        $this->assertNull(SkillAlias::find($alias->id));
    }

    public function test_retiring_with_a_replacement_records_the_duplicate_and_never_changes_profiles(): void
    {
        $youth = $this->youth();
        $gw = Skill::where('slug', 'google-workspace')->firstOrFail();
        $cl = Skill::where('slug', 'computer-literacy')->firstOrFail();
        $this->actingAs($youth)->postJson('/api/v1/me/talent/skills', ['skill_id' => $gw->id, 'proficiency' => 'advanced'])->assertCreated();
        $this->postJson('/api/v1/me/talent/skills', ['custom_name' => 'MS Excel', 'proficiency' => 'beginner'])->assertCreated();
        $profiles = DB::table('talent_skills')->orderBy('id')->get()->toArray();

        $this->actingAsFresh($this->editor());
        $this->patchJson("/api/v1/admin/skills/{$gw->id}", ['status' => 'retired', 'replaced_by_skill_id' => $gw->id])->assertUnprocessable()->assertJsonValidationErrors('replaced_by_skill_id');
        Skill::where('slug', 'java')->update(['status' => 'inactive']);
        $this->patchJson("/api/v1/admin/skills/{$gw->id}", ['status' => 'retired', 'replaced_by_skill_id' => Skill::where('slug', 'java')->value('id')])->assertUnprocessable();
        $this->patchJson("/api/v1/admin/skills/{$gw->id}", ['status' => 'retired', 'replaced_by_skill_id' => $cl->id])->assertOk()
            ->assertJsonPath('data.status', 'retired')->assertJsonPath('data.replaced_by.name', 'Computer literacy');

        $excel = Skill::where('slug', 'microsoft-excel')->firstOrFail();
        $this->patchJson("/api/v1/admin/skills/{$excel->id}", ['name' => 'Microsoft Excel spreadsheets'])->assertOk();
        $this->postJson("/api/v1/admin/skills/{$excel->id}/aliases", ['alias' => 'Excel 365'])->assertCreated();

        $this->assertEquals($profiles, DB::table('talent_skills')->orderBy('id')->get()->toArray(), 'profile entries are byte-identical');

        // The owner is offered the replacement; nothing was applied for them.
        $this->actingAsFresh($youth);
        $entry = collect($this->getJson('/api/v1/me/talent/skills')->json('data'))->firstWhere('name', 'Google Workspace');
        $this->assertSame('Computer literacy', $entry['skill']['replaced_by']['name']);

        // Reactivating clears the replacement.
        $this->actingAsFresh($this->editor());
        $this->patchJson("/api/v1/admin/skills/{$gw->id}", ['status' => 'active'])->assertOk()->assertJsonPath('data.replaced_by', null);
        $this->assertSame(1, TalentSkill::where('skill_id', $gw->id)->count());
    }

    public function test_catalogue_actions_are_audited_with_ids_and_field_names_only(): void
    {
        $editor = $this->editor();
        $this->actingAs($editor);
        $cat = $this->postJson('/api/v1/admin/skill-categories', ['name' => 'Creative crafts', 'description' => 'Hand crafts'])->json('data.id');
        $this->patchJson("/api/v1/admin/skill-categories/{$cat}", ['description' => 'Hand crafts and weaving'])->assertOk();
        $id = $this->postJson('/api/v1/admin/skills', ['name' => 'Basket weaving', 'skill_category_id' => $cat, 'skill_type' => 'technical'])->json('data.id');
        $this->patchJson("/api/v1/admin/skills/{$id}", ['description' => 'Traditional baskets'])->assertOk();
        $aliasSkill = $this->postJson("/api/v1/admin/skills/{$id}/aliases", ['alias' => 'Basketry'])->json('data');
        $this->deleteJson("/api/v1/admin/skills/{$id}/aliases/{$aliasSkill['aliases'][0]['id']}")->assertNoContent();
        $this->patchJson("/api/v1/admin/skills/{$id}", ['status' => 'retired'])->assertOk();

        $actions = AuditLog::where('action', 'like', 'catalogue.%')->orderBy('id')->pluck('action')->all();
        $this->assertSame([
            'catalogue.category_created', 'catalogue.category_updated', 'catalogue.skill_created', 'catalogue.skill_updated',
            'catalogue.alias_added', 'catalogue.alias_removed', 'catalogue.skill_updated', 'catalogue.skill_status_changed',
        ], $actions);
        foreach (AuditLog::where('action', 'like', 'catalogue.%')->get() as $entry) {
            $this->assertSame($editor->id, $entry->actor_id);
            $this->assertStringNotContainsString('Basket', json_encode($entry->metadata));
        }
    }

    public function test_catalogue_administration_is_rate_limited(): void
    {
        $this->actingAs($this->editor());
        for ($i = 0; $i < 60; $i++) {
            $this->getJson('/api/v1/admin/skill-categories')->assertOk();
        }
        $this->getJson('/api/v1/admin/skill-categories')->assertTooManyRequests();
    }
}
