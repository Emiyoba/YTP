<?php

namespace Tests\Feature\Talent;

use App\Models\User;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Talent\Models\CatalogueTerm;
use App\Modules\Talent\Models\Language;
use App\Modules\Talent\Models\Skill;
use App\Modules\Talent\Models\SkillCategory;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Checkpoint 4.2: anonymous, aggregated review of custom terms (D-064, D-069,
 * D-071). The 3-user threshold is only a review trigger; original entries are
 * never replaced or removed.
 */
class CatalogueReviewTest extends TalentTestCase
{
    /** @return list<User> */
    private function usersWithSkill(int $count, string $spelling = 'Chitenge printing'): array
    {
        $users = [];
        for ($i = 0; $i < $count; $i++) {
            $users[] = $user = $this->youth();
            $this->actingAsFresh($user)->postJson('/api/v1/me/talent/skills', ['custom_name' => $i === 1 ? strtoupper($spelling) : $spelling, 'proficiency' => 'advanced'])->assertCreated();
        }

        return $users;
    }

    private function editor(): User
    {
        return $this->user('iaz_catalogue_editor');
    }

    public function test_terms_below_the_threshold_are_not_listed_but_are_fully_usable(): void
    {
        [$a, $b] = $this->usersWithSkill(2);
        $this->actingAsFresh($this->editor());
        $this->getJson('/api/v1/admin/catalogue-terms?kind=skill')->assertOk()->assertJsonCount(0, 'data');

        // The threshold never affects display or use.
        $this->actingAsFresh($a);
        $this->getJson('/api/v1/me/talent/skills')->assertJsonPath('data.0.name', 'Chitenge printing')->assertJsonPath('data.0.source', 'custom');
        $id = $this->getJson('/api/v1/me/talent/skills')->json('data.0.id');
        $this->patchJson("/api/v1/me/talent/skills/{$id}", ['is_top' => true])->assertOk();

        // A rare term cannot be decided on (and so cannot be probed).
        $this->actingAsFresh($this->editor());
        $this->postJson('/api/v1/admin/catalogue-terms/skill/dismiss', ['term_key' => 'chitenge printing'])->assertUnprocessable()->assertJsonValidationErrors('term_key');
    }

    public function test_listed_terms_show_counts_and_one_spelling_but_never_who_uses_them(): void
    {
        $users = $this->usersWithSkill(3);
        $this->actingAsFresh($this->editor());
        $res = $this->getJson('/api/v1/admin/catalogue-terms?kind=skill')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.term_key', 'chitenge printing')->assertJsonPath('data.0.users', 3)->assertJsonPath('data.0.status', 'open');
        $this->assertSame(['term_key', 'sample', 'users', 'status', 'result', 'reviewed_at', 'note'], array_keys($res->json('data.0')));
        $body = $res->getContent();
        foreach ($users as $u) {
            $this->assertStringNotContainsString($u->id, $body);
            $this->assertStringNotContainsString($u->email, $body);
            $this->assertStringNotContainsString($u->first_name, $body);
        }
    }

    public function test_terms_already_matching_the_catalogue_are_not_listed(): void
    {
        $this->usersWithSkill(3, 'MS Excel');
        $this->actingAsFresh($this->editor());
        $this->getJson('/api/v1/admin/catalogue-terms?kind=skill')->assertJsonCount(0, 'data');
    }

    public function test_standardising_as_a_new_skill_keeps_every_original_entry(): void
    {
        $users = $this->usersWithSkill(3);
        $before = DB::table('talent_skills')->orderBy('id')->get()->toArray();

        $this->actingAsFresh($this->editor());
        $this->postJson('/api/v1/admin/catalogue-terms/skill/add', [
            'term_key' => 'chitenge printing', 'name' => 'Chitenge fabric printing',
            'skill_category_id' => SkillCategory::where('slug', 'creative-media')->value('id'), 'skill_type' => 'technical',
        ])->assertOk()->assertJsonPath('data.status', 'added');

        $skill = Skill::where('name', 'Chitenge fabric printing')->firstOrFail();
        $this->assertSame('custom_term', $skill->source);
        $this->assertSame(['Chitenge printing'], $skill->aliases()->pluck('alias')->all(), 'the users\' wording is kept as an alias');
        $this->assertEquals($before, DB::table('talent_skills')->orderBy('id')->get()->toArray(), 'no profile entry changed');

        // Each user keeps their own wording and is offered the link.
        $this->actingAsFresh($users[1]);
        $entry = $this->getJson('/api/v1/me/talent/skills')->json('data.0');
        $this->assertSame(['CHITENGE PRINTING', 'custom'], [$entry['name'], $entry['source']], 'user 1 typed it in capitals and keeps that');
        $this->assertSame('Chitenge fabric printing', $entry['catalogue_match']['name']);
        $this->patchJson("/api/v1/me/talent/skills/{$entry['id']}", ['skill_id' => $skill->id])->assertOk()->assertJsonPath('data.source', 'catalogue');

        $this->actingAsFresh($this->editor());
        $this->getJson('/api/v1/admin/catalogue-terms?kind=skill')->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/admin/catalogue-terms?kind=skill&status=added')->assertJsonPath('data.0.result', 'Chitenge fabric printing');
    }

    public function test_adding_as_an_alias_and_dismissing_change_only_the_catalogue(): void
    {
        $this->usersWithSkill(3, 'Spreadsheet work');
        $this->usersWithSkill(3, 'Being nice');
        $before = DB::table('talent_skills')->orderBy('id')->get()->toArray();
        $excel = Skill::where('slug', 'microsoft-excel')->firstOrFail();

        $this->actingAsFresh($this->editor());
        $this->postJson('/api/v1/admin/catalogue-terms/skill/alias', ['term_key' => 'spreadsheet work', 'skill_id' => $excel->id])->assertOk()->assertJsonPath('data.status', 'aliased');
        $this->assertContains('Spreadsheet work', $excel->aliases()->pluck('alias')->all());

        $this->postJson('/api/v1/admin/catalogue-terms/skill/dismiss', ['term_key' => 'being nice', 'note' => 'Covered by interpersonal skills'])->assertOk()->assertJsonPath('data.status', 'dismissed');
        $this->assertEquals($before, DB::table('talent_skills')->orderBy('id')->get()->toArray());
        $this->getJson('/api/v1/admin/catalogue-terms?kind=skill&status=dismissed')->assertJsonPath('data.0.note', 'Covered by interpersonal skills');

        // Decisions are final unless a dismissed term is reopened.
        $this->postJson('/api/v1/admin/catalogue-terms/skill/dismiss', ['term_key' => 'being nice'])->assertStatus(409);
        $this->postJson('/api/v1/admin/catalogue-terms/skill/reopen', ['term_key' => 'spreadsheet work'])->assertStatus(409);
        $this->postJson('/api/v1/admin/catalogue-terms/skill/reopen', ['term_key' => 'being nice'])->assertOk()->assertJsonPath('data.status', 'open');
        $this->getJson('/api/v1/admin/catalogue-terms?kind=skill')->assertJsonPath('data.0.term_key', 'being nice');
    }

    public function test_language_terms_can_be_linked_to_a_listed_language_and_users_are_offered_the_link(): void
    {
        $users = [];
        foreach (['Cinyanja', 'cinyanja', 'CiNyanja'] as $spelling) {
            $users[] = $u = $this->youth();
            $this->actingAsFresh($u)->postJson('/api/v1/me/talent/languages', ['custom_name' => $spelling, 'level' => 'fluent', 'written' => 'basic'])->assertCreated();
        }
        $before = DB::table('talent_languages')->orderBy('id')->get()->toArray();
        $nyanja = Language::where('slug', 'nyanja')->firstOrFail();

        $this->actingAsFresh($this->editor());
        $this->getJson('/api/v1/admin/catalogue-terms?kind=language')->assertJsonPath('data.0.users', 3);
        $this->postJson('/api/v1/admin/catalogue-terms/language/add', ['term_key' => 'cinyanja', 'name' => 'Cinyanja', 'skill_category_id' => SkillCategory::value('id'), 'skill_type' => 'technical'])
            ->assertUnprocessable();
        $this->postJson('/api/v1/admin/catalogue-terms/language/alias', ['term_key' => 'cinyanja', 'language_id' => $nyanja->id])->assertOk();
        $this->assertEquals($before, DB::table('talent_languages')->orderBy('id')->get()->toArray());
        $this->getJson('/api/v1/admin/catalogue-terms?kind=language')->assertJsonCount(0, 'data');

        $this->actingAsFresh($users[0]);
        $entry = $this->getJson('/api/v1/me/talent/languages')->json('data.0');
        $this->assertSame(['Cinyanja', 'custom', 'Nyanja'], [$entry['name'], $entry['source'], $entry['catalogue_match']['name']]);
        $this->patchJson("/api/v1/me/talent/languages/{$entry['id']}", ['language_id' => $nyanja->id])->assertOk()->assertJsonPath('data.name', 'Nyanja');
    }

    public function test_review_decisions_are_audited_without_the_typed_text(): void
    {
        $this->usersWithSkill(3, 'Secretive craft');
        $editor = $this->editor();
        $this->actingAsFresh($editor);
        $this->postJson('/api/v1/admin/catalogue-terms/skill/dismiss', ['term_key' => 'secretive craft'])->assertOk();
        $this->postJson('/api/v1/admin/catalogue-terms/skill/reopen', ['term_key' => 'secretive craft'])->assertOk();

        $entries = AuditLog::where('action', 'like', 'catalogue.term_%')->orderBy('id')->get();
        $this->assertSame(['catalogue.term_dismissed', 'catalogue.term_reopened'], $entries->pluck('action')->all());
        foreach ($entries as $e) {
            $this->assertSame($editor->id, $e->actor_id);
            $this->assertStringNotContainsString('ecretive', json_encode($e->toArray()));
        }
    }

    public function test_the_decisions_table_holds_no_user_identifiers_and_enforces_its_rules(): void
    {
        $this->assertSame(
            ['id', 'kind', 'term_key', 'sample', 'status', 'resulting_skill_id', 'resulting_language_id', 'reviewed_by', 'reviewed_at', 'review_note', 'created_at', 'updated_at'],
            array_column(DB::select("select column_name from information_schema.columns where table_name = 'catalogue_terms' order by ordinal_position"), 'column_name')
        );
        foreach ([
            ['kind' => 'skill', 'term_key' => 'x', 'sample' => 'x', 'status' => 'added'],
            ['kind' => 'language', 'term_key' => 'y', 'sample' => 'y', 'status' => 'added', 'resulting_language_id' => Language::value('id')],
            ['kind' => 'person', 'term_key' => 'z', 'sample' => 'z', 'status' => 'open'],
        ] as $row) {
            try {
                DB::transaction(fn () => DB::table('catalogue_terms')->insert($row + ['id' => (string) str()->uuid()]));
                $this->fail('accepted '.json_encode($row));
            } catch (QueryException $e) {
                $this->assertSame('23514', $e->getCode());
            }
        }
        $this->assertSame(0, CatalogueTerm::count());
    }
}
