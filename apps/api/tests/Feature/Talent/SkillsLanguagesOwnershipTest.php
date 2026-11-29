<?php

namespace Tests\Feature\Talent;

use App\Models\User;
use App\Modules\Identity\Services\AccountDeletionService;
use App\Modules\Talent\Models\Language;
use App\Modules\Talent\Models\Skill;
use App\Modules\Talent\Models\TalentLanguage;
use App\Modules\Talent\Models\TalentSkill;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;

/** Stage 4.1 criterion 8: ownership / IDOR suite for skills and languages. */
class SkillsLanguagesOwnershipTest extends TalentTestCase
{
    /** @return array<string, array{string, class-string}> */
    public static function collections(): array
    {
        return ['skills' => ['skills', TalentSkill::class], 'languages' => ['languages', TalentLanguage::class]];
    }

    /** @return array<string, mixed> */
    private function payload(string $path): array
    {
        return $path === 'skills'
            ? ['custom_name' => 'Chitenge printing', 'proficiency' => 'advanced']
            : ['custom_name' => 'Lamba', 'level' => 'fluent', 'written' => 'basic'];
    }

    #[DataProvider('collections')]
    public function test_another_users_entries_cannot_be_read_changed_linked_deleted_or_reordered(string $path, string $model): void
    {
        $owner = $this->youth();
        $id = $this->actingAs($owner)->postJson("/api/v1/me/talent/{$path}", $this->payload($path))->assertCreated()->json('data.id');
        $before = $model::findOrFail($id)->toArray();

        $this->actingAsFresh($this->youth());
        $this->getJson("/api/v1/me/talent/{$path}")->assertOk()->assertJsonCount(0, 'data');
        // 404 before validation, even with an invalid body (no existence leak).
        $this->patchJson("/api/v1/me/talent/{$path}/{$id}", ['proficiency' => 'nonsense', 'level' => 'nonsense'])->assertNotFound();
        $this->patchJson("/api/v1/me/talent/{$path}/{$id}", ['custom_name' => 'Hijacked'])->assertNotFound();
        $link = $path === 'skills' ? ['skill_id' => Skill::where('slug', 'python')->value('id')] : ['language_id' => Language::where('slug', 'english')->value('id')];
        $this->patchJson("/api/v1/me/talent/{$path}/{$id}", $link)->assertNotFound();
        $this->deleteJson("/api/v1/me/talent/{$path}/{$id}")->assertNotFound();
        if ($path === 'languages') {
            $this->putJson('/api/v1/me/talent/languages/order', ['ids' => [$id]])->assertUnprocessable();
        }

        $this->assertEquals($before, $model::findOrFail($id)->toArray(), 'Owner data must be unchanged');
    }

    #[DataProvider('collections')]
    public function test_unknown_and_malformed_ids_return_404(string $path, string $model): void
    {
        $this->actingAs($this->youth());
        $this->patchJson("/api/v1/me/talent/{$path}/not-a-uuid", $this->payload($path))->assertNotFound();
        $this->deleteJson("/api/v1/me/talent/{$path}/".Str::uuid())->assertNotFound();
    }

    #[DataProvider('collections')]
    public function test_guests_non_youth_unverified_and_suspended_users_are_refused(string $path, string $model): void
    {
        $this->getJson("/api/v1/me/talent/{$path}")->assertUnauthorized();
        $this->postJson("/api/v1/me/talent/{$path}", $this->payload($path))->assertUnauthorized();

        foreach (['employer', 'client', 'mentor', 'training_partner', 'iaz_staff', 'iaz_admin', 'super_admin'] as $role) {
            $this->actingAsFresh($this->user($role));
            $this->getJson("/api/v1/me/talent/{$path}")->assertForbidden();
            $this->postJson("/api/v1/me/talent/{$path}", $this->payload($path))->assertForbidden();
        }

        $this->actingAsFresh(User::factory()->unverified()->withRoles('youth')->create());
        $this->postJson("/api/v1/me/talent/{$path}", $this->payload($path))->assertForbidden();

        $this->actingAsFresh(User::factory()->suspended()->withRoles('youth')->create());
        $this->getJson("/api/v1/me/talent/{$path}")->assertForbidden()->assertJsonPath('code', 'account_suspended');

        $this->assertSame(0, $model::count());
    }

    public function test_entries_are_not_returned_by_any_other_endpoint(): void
    {
        $owner = $this->youth();
        $this->actingAs($owner)->postJson('/api/v1/me/talent/skills', ['custom_name' => 'Kapenta fishing nets', 'proficiency' => 'advanced'])->assertCreated();
        $this->postJson('/api/v1/me/talent/languages', ['custom_name' => 'Mambwe', 'level' => 'fluent', 'written' => 'none'])->assertCreated();

        foreach (['/api/v1/me/talent-profile', '/api/v1/me/privacy', '/api/v1/me', '/api/v1/reference/skills?search=kapenta'] as $uri) {
            $body = $this->getJson($uri)->getContent();
            $this->assertStringNotContainsString('Kapenta', $body, $uri);
            $this->assertStringNotContainsString('Mambwe', $body, $uri);
        }
        $this->actingAsFresh($this->user('super_admin'));
        $this->assertStringNotContainsString('Kapenta', $this->getJson("/api/v1/admin/users/{$owner->id}")->getContent());
    }

    public function test_deleting_the_account_removes_entries_but_never_catalogue_rows(): void
    {
        $owner = $this->youth();
        $this->actingAs($owner)->postJson('/api/v1/me/talent/skills', ['skill_id' => Skill::where('slug', 'python')->value('id'), 'proficiency' => 'advanced'])->assertCreated();
        $this->postJson('/api/v1/me/talent/languages', ['language_id' => Language::where('slug', 'english')->value('id'), 'level' => 'fluent', 'written' => 'fluent'])->assertCreated();
        $skills = Skill::count();

        app(AccountDeletionService::class)->delete($owner->fresh());

        $this->assertSame(0, TalentSkill::count() + TalentLanguage::count());
        $this->assertSame($skills, Skill::count());
        $this->assertNotNull(Language::where('slug', 'english')->first());
    }
}
