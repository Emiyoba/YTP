<?php

namespace Tests\Feature\Talent\Moderation;

use App\Modules\Talent\Models\Skill;
use App\Modules\Talent\Models\SkillCategory;

/** Checkpoint 4.3 P2: catalogue conflict safeguard and the review list (M2_PLAN §1c rule 9). */
class CatalogueSafeguardTest extends ModerationTestCase
{
    private const NEUTRAL = "This name can't be used in the catalogue. Choose a different name.";

    public function test_catalogue_names_matching_an_active_restriction_are_refused_neutrally(): void
    {
        $this->restriction('Bad name');
        $editor = $this->user('iaz_catalogue_editor');
        $this->actingAs($editor);
        $category = SkillCategory::where('slug', 'digital-ict')->value('id');

        $create = $this->postJson('/api/v1/admin/skills', ['name' => 'BAD  name', 'skill_category_id' => $category, 'skill_type' => 'technical'])->assertUnprocessable();
        $this->assertSame(self::NEUTRAL, $create->json('errors.name.0'));
        $excel = Skill::where('slug', 'microsoft-excel')->firstOrFail();
        $this->assertSame(self::NEUTRAL, $this->patchJson("/api/v1/admin/skills/{$excel->id}", ['name' => 'Bad name'])->json('errors.name.0'));
        $this->assertSame(self::NEUTRAL, $this->postJson("/api/v1/admin/skills/{$excel->id}/aliases", ['alias' => 'bad name'])->json('errors.alias.0'));

        // Identical whether or not anyone uses the wording.
        $this->customSkill($this->youth(), 'Bad name');
        $this->actingAsFresh($editor);
        $again = $this->postJson('/api/v1/admin/skills', ['name' => 'Bad name', 'skill_category_id' => $category, 'skill_type' => 'technical']);
        $this->assertSame($create->getContent(), $again->getContent());
        $this->assertStringNotContainsString('restrict', strtolower($create->getContent()));
    }

    public function test_reactivating_a_skill_whose_name_or_alias_is_restricted_is_refused(): void
    {
        $skill = Skill::where('slug', 'google-workspace')->firstOrFail();
        $skill->update(['status' => 'inactive']);
        $this->restriction('G Suite'); // an alias of the skill
        $this->actingAs($this->user('iaz_catalogue_editor'));

        $this->assertSame(self::NEUTRAL, $this->patchJson("/api/v1/admin/skills/{$skill->id}", ['status' => 'active'])->json('errors.status.0'));
        $this->assertSame('inactive', $skill->fresh()->status);
    }

    public function test_restricted_wordings_drop_out_of_the_anonymous_review_list(): void
    {
        foreach ([1, 2, 3] as $i) {
            $this->customSkill($this->youth(), 'Review word');
        }
        $this->actingAs($this->user('iaz_catalogue_editor'));
        $this->getJson('/api/v1/admin/catalogue-terms?kind=skill')->assertJsonCount(1, 'data');
        $this->restriction('Review word');
        $res = $this->getJson('/api/v1/admin/catalogue-terms?kind=skill')->assertJsonCount(0, 'data');
        $this->assertStringNotContainsString('restrict', strtolower($res->getContent()));
    }

    public function test_catalogue_editors_cannot_reach_any_moderation_route(): void
    {
        $this->actingAs($this->user('iaz_catalogue_editor'));
        $this->getJson('/api/v1/admin/moderation/restrictions')->assertForbidden();
    }
}
