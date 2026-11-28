<?php

namespace Tests\Feature\Talent;

use App\Modules\Audit\Models\AuditLog;
use App\Modules\Talent\Models\Skill;
use App\Modules\Talent\Models\TalentSkill;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/** Stage 4.1 criteria 4, 5, 9–11: user skills, catalogue or custom (D-057, D-064, D-066, D-069, D-070). */
class TalentSkillsApiTest extends TalentTestCase
{
    private function skillId(string $slug): string
    {
        return Skill::where('slug', $slug)->value('id');
    }

    public function test_a_catalogue_skill_and_a_custom_skill_are_both_usable_immediately(): void
    {
        $this->actingAs($this->youth());

        $this->postJson('/api/v1/me/talent/skills', ['skill_id' => $this->skillId('python'), 'proficiency' => 'intermediate', 'experience' => '1_2'])
            ->assertCreated()->assertJsonPath('data.name', 'Python')->assertJsonPath('data.source', 'catalogue')
            ->assertJsonPath('data.skill.category.name', 'Digital and ICT')
            ->assertJsonPath('data.verification', ['status' => 'self_declared', 'label' => 'Self-declared']);

        // A skill nobody else uses: shown and usable straight away, no threshold, no approval.
        $this->postJson('/api/v1/me/talent/skills', ['custom_name' => 'Chitenge garment printing', 'proficiency' => 'advanced', 'is_top' => true])
            ->assertCreated()->assertJsonPath('data.name', 'Chitenge garment printing')->assertJsonPath('data.source', 'custom')
            ->assertJsonPath('data.skill', null)->assertJsonPath('data.is_top', true)
            ->assertJsonPath('data.verification.label', 'Self-declared');

        $list = $this->getJson('/api/v1/me/talent/skills')->assertOk()->assertJsonPath('limit', 50)->assertJsonPath('top_limit', 5);
        // Top skills first, then proficiency.
        $this->assertSame(['Chitenge garment printing', 'Python'], collect($list->json('data'))->pluck('name')->all());
        // No approval state exists on a profile entry.
        foreach (['status', 'approval', 'approved', 'pending', 'review_status'] as $field) {
            $this->assertArrayNotHasKey($field, $list->json('data.0'));
        }
    }

    public function test_exactly_one_of_catalogue_skill_or_custom_name(): void
    {
        $this->actingAs($this->youth());
        $this->postJson('/api/v1/me/talent/skills', ['proficiency' => 'beginner'])->assertUnprocessable()->assertJsonValidationErrors(['skill_id', 'custom_name']);
        $this->postJson('/api/v1/me/talent/skills', ['skill_id' => $this->skillId('python'), 'custom_name' => 'Python', 'proficiency' => 'beginner'])
            ->assertUnprocessable()->assertJsonValidationErrors('skill_id');
        $this->postJson('/api/v1/me/talent/skills', ['custom_name' => 'x', 'proficiency' => 'beginner'])->assertUnprocessable()->assertJsonValidationErrors('custom_name');
        $this->postJson('/api/v1/me/talent/skills', ['custom_name' => '!!!', 'proficiency' => 'beginner'])->assertUnprocessable()->assertJsonValidationErrors('custom_name');
        $this->postJson('/api/v1/me/talent/skills', ['custom_name' => str_repeat('a', 81), 'proficiency' => 'beginner'])->assertUnprocessable();

        $user = $this->youth();
        $this->assertDatabaseRefuses(fn () => DB::table('talent_skills')->insert(['id' => (string) str()->uuid(), 'user_id' => $user->id, 'skill_id' => $this->skillId('java'), 'custom_name' => 'Java', 'custom_key' => 'java', 'proficiency' => 'beginner']));
        $this->assertDatabaseRefuses(fn () => DB::table('talent_skills')->insert(['id' => (string) str()->uuid(), 'user_id' => $user->id, 'proficiency' => 'beginner']));
    }

    public function test_only_active_catalogue_skills_can_be_newly_chosen(): void
    {
        $this->actingAs($this->youth());
        Skill::where('slug', 'java')->update(['status' => 'inactive']);
        Skill::where('slug', 'php')->update(['status' => 'retired']);
        foreach (['java', 'php'] as $slug) {
            $this->postJson('/api/v1/me/talent/skills', ['skill_id' => $this->skillId($slug), 'proficiency' => 'beginner'])
                ->assertUnprocessable()->assertJsonValidationErrors('skill_id');
        }
        $this->postJson('/api/v1/me/talent/skills', ['skill_id' => (string) str()->uuid(), 'proficiency' => 'beginner'])->assertUnprocessable();
        // The same skill in the user's own words is always possible.
        $this->postJson('/api/v1/me/talent/skills', ['custom_name' => 'Java', 'proficiency' => 'beginner'])->assertCreated();
    }

    public function test_duplicates_per_user_are_refused_in_the_api_and_the_database(): void
    {
        $user = $this->youth();
        $this->actingAs($user);
        $this->postJson('/api/v1/me/talent/skills', ['skill_id' => $this->skillId('python'), 'proficiency' => 'beginner'])->assertCreated();
        $this->postJson('/api/v1/me/talent/skills', ['skill_id' => $this->skillId('python'), 'proficiency' => 'expert'])->assertUnprocessable()->assertJsonValidationErrors('skill_id');

        $this->postJson('/api/v1/me/talent/skills', ['custom_name' => 'Chitenge printing', 'proficiency' => 'beginner'])->assertCreated();
        $this->postJson('/api/v1/me/talent/skills', ['custom_name' => '  CHITENGE   printing ', 'proficiency' => 'beginner'])->assertUnprocessable()->assertJsonValidationErrors('custom_name');

        $this->assertDatabaseRefuses(fn () => DB::table('talent_skills')->insert(['id' => (string) str()->uuid(), 'user_id' => $user->id, 'skill_id' => $this->skillId('python'), 'proficiency' => 'beginner']));
        $this->assertDatabaseRefuses(fn () => DB::table('talent_skills')->insert(['id' => (string) str()->uuid(), 'user_id' => $user->id, 'custom_name' => 'chitenge printing', 'custom_key' => 'chitenge printing', 'proficiency' => 'beginner']));

        // Another user may add the same skills.
        $this->actingAsFresh($this->youth());
        $this->postJson('/api/v1/me/talent/skills', ['skill_id' => $this->skillId('python'), 'proficiency' => 'beginner'])->assertCreated();
        $this->postJson('/api/v1/me/talent/skills', ['custom_name' => 'Chitenge printing', 'proficiency' => 'beginner'])->assertCreated();
    }

    public function test_proficiency_and_experience_are_limited_to_the_defined_values(): void
    {
        $user = $this->youth();
        $this->actingAs($user);
        foreach (['master', '', null] as $bad) {
            $this->postJson('/api/v1/me/talent/skills', ['custom_name' => 'Pottery', 'proficiency' => $bad])->assertUnprocessable()->assertJsonValidationErrors('proficiency');
        }
        $this->postJson('/api/v1/me/talent/skills', ['custom_name' => 'Pottery', 'proficiency' => 'expert', 'experience' => '10'])->assertUnprocessable()->assertJsonValidationErrors('experience');
        foreach (['lt_1', '1_2', '3_5', 'gt_5'] as $i => $band) {
            $this->postJson('/api/v1/me/talent/skills', ['custom_name' => "Craft {$i}", 'proficiency' => TalentSkill::PROFICIENCIES[$i], 'experience' => $band])->assertCreated();
        }
        $this->assertDatabaseRefuses(fn () => DB::table('talent_skills')->insert(['id' => (string) str()->uuid(), 'user_id' => $user->id, 'custom_name' => 'Weaving', 'custom_key' => 'weaving', 'proficiency' => 'master']));
        $this->assertDatabaseRefuses(fn () => DB::table('talent_skills')->insert(['id' => (string) str()->uuid(), 'user_id' => $user->id, 'custom_name' => 'Weaving', 'custom_key' => 'weaving', 'proficiency' => 'expert', 'experience' => '10']));
    }

    public function test_at_most_50_skills_and_5_top_skills(): void
    {
        $user = $this->youth();
        $this->actingAs($user);
        for ($i = 1; $i <= 50; $i++) {
            if ($i % 25 === 0) {
                $this->resetRateLimits(); // the shared 30/min write limit is tested elsewhere
            }
            $this->postJson('/api/v1/me/talent/skills', ['custom_name' => "Skill number {$i}", 'proficiency' => 'beginner', 'is_top' => $i <= 5])->assertCreated();
        }
        $this->postJson('/api/v1/me/talent/skills', ['custom_name' => 'Skill number 51', 'proficiency' => 'beginner'])->assertUnprocessable()->assertJsonValidationErrors('limit');

        $sixth = TalentSkill::where('user_id', $user->id)->where('is_top', false)->value('id');
        $this->patchJson("/api/v1/me/talent/skills/{$sixth}", ['is_top' => true])->assertUnprocessable()->assertJsonValidationErrors('is_top');
        $this->assertDatabaseRefuses(fn () => DB::table('talent_skills')->where('id', $sixth)->update(['is_top' => true]));

        // Unmarking one frees a place.
        $top = TalentSkill::where('user_id', $user->id)->where('is_top', true)->value('id');
        $this->patchJson("/api/v1/me/talent/skills/{$top}", ['is_top' => false])->assertOk();
        $this->patchJson("/api/v1/me/talent/skills/{$sixth}", ['is_top' => true])->assertOk()->assertJsonPath('data.is_top', true);
    }

    public function test_partial_updates_rename_custom_entries_only(): void
    {
        $this->actingAs($this->youth());
        $custom = $this->postJson('/api/v1/me/talent/skills', ['custom_name' => 'Chitenge printing', 'proficiency' => 'beginner', 'experience' => '1_2'])->json('data.id');
        $catalogue = $this->postJson('/api/v1/me/talent/skills', ['skill_id' => $this->skillId('python'), 'proficiency' => 'beginner'])->json('data.id');

        $this->patchJson("/api/v1/me/talent/skills/{$custom}", ['proficiency' => 'advanced'])->assertOk()
            ->assertJsonPath('data.proficiency', 'advanced')->assertJsonPath('data.experience', '1_2')->assertJsonPath('data.name', 'Chitenge printing');
        $this->patchJson("/api/v1/me/talent/skills/{$custom}", ['custom_name' => 'Chitenge fabric printing'])->assertOk()->assertJsonPath('data.name', 'Chitenge fabric printing');
        $this->patchJson("/api/v1/me/talent/skills/{$custom}", ['experience' => null])->assertOk()->assertJsonPath('data.experience', null);
        $this->patchJson("/api/v1/me/talent/skills/{$catalogue}", ['custom_name' => 'Snake handling'])->assertUnprocessable()->assertJsonValidationErrors('custom_name');
        $this->patchJson("/api/v1/me/talent/skills/{$custom}", ['proficiency' => 'guru'])->assertUnprocessable();
        $this->patchJson("/api/v1/me/talent/skills/{$custom}", [])->assertOk();
    }

    public function test_linking_to_the_catalogue_happens_only_at_the_users_request(): void
    {
        $this->actingAs($this->youth());
        // Typed in the user's own words, although the catalogue has it as an alias: kept as typed.
        $id = $this->postJson('/api/v1/me/talent/skills', ['custom_name' => 'MS Excel', 'proficiency' => 'intermediate', 'is_top' => true])
            ->assertCreated()->assertJsonPath('data.source', 'custom')->json('data.id');
        $excel = $this->skillId('microsoft-excel');
        $this->getJson('/api/v1/me/talent/skills')->assertJsonPath('data.0.catalogue_match', ['id' => $excel, 'name' => 'Microsoft Excel'])
            ->assertJsonPath('data.0.name', 'MS Excel');

        $this->patchJson("/api/v1/me/talent/skills/{$id}", ['skill_id' => $this->skillId('python')])->assertUnprocessable()->assertJsonValidationErrors('skill_id');
        $this->patchJson("/api/v1/me/talent/skills/{$id}", ['skill_id' => $excel])->assertOk()
            ->assertJsonPath('data.source', 'catalogue')->assertJsonPath('data.name', 'Microsoft Excel')
            ->assertJsonPath('data.proficiency', 'intermediate')->assertJsonPath('data.is_top', true);
        $this->assertSame(1, AuditLog::where('action', 'talent.skill_linked')->count());
    }

    public function test_a_retired_skill_stays_on_the_profile_and_its_replacement_is_offered(): void
    {
        $this->actingAs($this->youth());
        $id = $this->postJson('/api/v1/me/talent/skills', ['skill_id' => $this->skillId('google-workspace'), 'proficiency' => 'advanced'])->json('data.id');
        Skill::where('slug', 'google-workspace')->update(['status' => 'retired', 'replaced_by_skill_id' => $this->skillId('computer-literacy')]);

        $this->getJson('/api/v1/me/talent/skills')->assertJsonPath('data.0.name', 'Google Workspace')
            ->assertJsonPath('data.0.skill.active', false)->assertJsonPath('data.0.skill.replaced_by.name', 'Computer literacy');
        $this->patchJson("/api/v1/me/talent/skills/{$id}", ['proficiency' => 'expert'])->assertOk()->assertJsonPath('data.name', 'Google Workspace');
        $this->patchJson("/api/v1/me/talent/skills/{$id}", ['skill_id' => $this->skillId('computer-literacy')])->assertOk()->assertJsonPath('data.name', 'Computer literacy');
    }

    public function test_removal_and_audit_entries_carry_ids_and_field_names_only(): void
    {
        $user = $this->youth();
        $this->actingAs($user);
        $id = $this->postJson('/api/v1/me/talent/skills', ['custom_name' => 'Secret herbal remedy recipes', 'proficiency' => 'expert'])->json('data.id');
        $this->patchJson("/api/v1/me/talent/skills/{$id}", ['proficiency' => 'beginner'])->assertOk();
        $this->deleteJson("/api/v1/me/talent/skills/{$id}")->assertNoContent();
        $this->assertSame(0, TalentSkill::count());

        $entries = AuditLog::where('action', 'like', 'talent.skill_%')->orderBy('id')->get();
        $this->assertSame(['talent.skill_added', 'talent.skill_updated', 'talent.skill_deleted'], $entries->pluck('action')->all());
        $this->assertSame(['proficiency'], $entries[1]->metadata['fields']);
        foreach ($entries as $entry) {
            $json = json_encode($entry->toArray());
            $this->assertStringNotContainsString('herbal', $json);
            $this->assertStringNotContainsString('beginner', $json);
            $this->assertStringNotContainsString('expert', $json);
        }
    }

    public function test_custom_text_is_stored_as_plain_text(): void
    {
        $this->actingAs($this->youth());
        $this->postJson('/api/v1/me/talent/skills', ['custom_name' => "Event\u{0007} décor <b>design</b>", 'proficiency' => 'beginner'])
            ->assertCreated()->assertJsonPath('data.name', 'Event décor <b>design</b>');
    }

    public function test_skills_and_languages_never_change_completion(): void
    {
        $user = $this->youth();
        $this->saveProfile($user);
        $before = $this->getJson('/api/v1/me/talent/completeness')->assertOk()->json();
        $this->assertSame(8, $before['total']);

        $this->postJson('/api/v1/me/talent/skills', ['skill_id' => $this->skillId('python'), 'proficiency' => 'beginner'])
            ->assertJsonPath('completeness.percent', $before['percent'])->assertJsonPath('completeness.total', 8);
        $this->postJson('/api/v1/me/talent/skills', ['custom_name' => 'Chitenge printing', 'proficiency' => 'beginner'])->assertJsonPath('completeness.percent', $before['percent']);
        $this->postJson('/api/v1/me/talent/languages', ['custom_name' => 'Lamba', 'level' => 'fluent', 'written' => 'basic'])->assertJsonPath('completeness.percent', $before['percent']);

        $after = $this->getJson('/api/v1/me/talent/completeness')->json();
        $this->assertSame($before, $after);
        $this->assertNotContains('skills', collect($after['items'])->pluck('key')->all());
        $this->assertNotContains('languages', collect($after['items'])->pluck('key')->all());
    }

    private function assertDatabaseRefuses(callable $write): void
    {
        try {
            DB::transaction($write);
            $this->fail('The database accepted an invalid write');
        } catch (QueryException $e) {
            $this->assertContains($e->getCode(), ['23505', '23514', '23502'], $e->getMessage());
        }
    }
}
