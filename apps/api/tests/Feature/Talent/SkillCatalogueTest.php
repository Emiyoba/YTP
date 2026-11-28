<?php

namespace Tests\Feature\Talent;

use App\Modules\Talent\Models\Skill;
use App\Modules\Talent\Models\SkillAlias;
use App\Modules\Talent\Models\SkillCategory;
use App\Modules\Talent\Support\TermKey;
use Database\Seeders\SkillCatalogueSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;

/** Stage 4.1 criteria 1–3: catalogue seed, duplicate prevention, search (D-055, D-056, D-072). */
class SkillCatalogueTest extends TalentTestCase
{
    public function test_the_13_approved_categories_and_starter_skills_are_seeded_with_source_iaz(): void
    {
        $this->assertSame(13, SkillCategory::count());
        $this->assertSame(
            ['digital-ict', 'business-admin', 'sales-marketing', 'creative-media', 'engineering-trades', 'health-care', 'agriculture-environment',
                'education-training', 'hospitality-tourism', 'law-public', 'research-data', 'transport-logistics', 'transferable'],
            SkillCategory::orderBy('sort_order')->pluck('slug')->all()
        );
        $this->assertSame('Transport, logistics and supply chain', SkillCategory::where('slug', 'transport-logistics')->value('name'));
        $this->assertSame(0, SkillCategory::whereRaw("coalesce(description, '') = ''")->count());

        $this->assertGreaterThanOrEqual(200, Skill::count());
        $this->assertSame(Skill::count(), Skill::where('source', 'iaz')->where('status', 'active')->count());
        $this->assertSame(0, Skill::whereNotNull('external_scheme')->orWhereNotNull('external_code')->orWhereNotNull('external_uri')->count(), 'external columns present and unused');
        $this->assertSame(Skill::whereHas('category', fn ($q) => $q->where('slug', 'transferable'))->count(), Skill::where('skill_type', 'transferable')->count());
        $this->assertSame(Skill::count(), Skill::whereHas('category')->count());
    }

    public function test_seeding_again_changes_nothing_and_never_overwrites_catalogue_edits(): void
    {
        $excel = Skill::where('slug', 'microsoft-excel')->firstOrFail();
        $excel->update(['name' => 'Spreadsheet software (Excel)']);
        SkillCategory::where('slug', 'digital-ict')->update(['description' => 'Edited by the catalogue team']);
        SkillAlias::where('alias', 'MS Word')->delete();
        $counts = [SkillCategory::count(), Skill::count(), SkillAlias::count()];

        $this->seed(SkillCatalogueSeeder::class);
        $this->seed(SkillCatalogueSeeder::class);

        $this->assertSame('Spreadsheet software (Excel)', $excel->fresh()->name);
        $this->assertSame('Edited by the catalogue team', SkillCategory::where('slug', 'digital-ict')->value('description'));
        // The removed alias is free again, so it is re-added; nothing else changes.
        $this->assertSame([$counts[0], $counts[1], $counts[2] + 1], [SkillCategory::count(), Skill::count(), SkillAlias::count()]);
    }

    /** @return array<string, array{string, string}> */
    public static function normalisations(): array
    {
        return [
            'case and spacing' => ['  Microsoft   EXCEL ', 'microsoft excel'],
            'c++ kept' => ['C++', 'c++'],
            'c# kept' => ['C#', 'c#'],
            '.net kept' => ['.NET', '.net'],
            'trailing dot removed' => ['Excel.', 'excel'],
            'ampersand' => ['M&E', 'm and e'],
            'hyphen and slash' => ['Front-end/Back-end', 'front end back end'],
            'accents kept' => ['Café', 'café'],
            'compatibility forms' => ['Ｅｘｃｅｌ', 'excel'],
        ];
    }

    #[DataProvider('normalisations')]
    public function test_term_keys_are_normalised(string $input, string $expected): void
    {
        $this->assertSame($expected, TermKey::of($input));
    }

    public function test_c_cpp_csharp_and_dotnet_stay_distinct(): void
    {
        $category = SkillCategory::where('slug', 'digital-ict')->value('id');
        foreach (['C', 'C++', 'C#', '.NET'] as $name) {
            Skill::create(['slug' => 'lang-'.md5($name), 'name' => $name, 'skill_category_id' => $category, 'skill_type' => 'technical']);
        }
        $this->assertSame(4, Skill::whereIn('name_key', ['c', 'c++', 'c#', '.net'])->count());
    }

    public function test_the_database_refuses_duplicate_names_and_aliases_across_both_tables(): void
    {
        $category = SkillCategory::where('slug', 'digital-ict')->value('id');
        $excel = Skill::where('slug', 'microsoft-excel')->firstOrFail();

        $attempts = [
            'skill name equal to another skill name' => fn () => Skill::create(['slug' => 'x1', 'name' => 'microsoft  excel', 'skill_category_id' => $category, 'skill_type' => 'technical']),
            'skill name equal to an alias' => fn () => Skill::create(['slug' => 'x2', 'name' => 'MS-Excel', 'skill_category_id' => $category, 'skill_type' => 'technical']),
            'alias equal to a skill name' => fn () => SkillAlias::create(['skill_id' => $excel->id, 'alias' => 'Python']),
            'alias equal to another alias' => fn () => SkillAlias::create(['skill_id' => $excel->id, 'alias' => 'HTML']),
        ];
        foreach ($attempts as $label => $attempt) {
            try {
                DB::transaction($attempt);
                $this->fail("Accepted: {$label}");
            } catch (QueryException $e) {
                $this->assertSame('23505', $e->getCode(), $label);
            }
        }
    }

    public function test_slugs_are_immutable_and_replacements_only_for_retired_skills(): void
    {
        $excel = Skill::where('slug', 'microsoft-excel')->firstOrFail();
        $sheets = Skill::where('slug', 'google-workspace')->firstOrFail();

        $this->assertDatabaseRefuses(fn () => DB::table('skills')->where('id', $excel->id)->update(['slug' => 'excel']));
        $this->assertDatabaseRefuses(fn () => DB::table('skills')->where('id', $excel->id)->update(['replaced_by_skill_id' => $sheets->id]));
        $this->assertDatabaseRefuses(fn () => DB::table('skills')->where('id', $excel->id)->update(['status' => 'retired', 'replaced_by_skill_id' => $excel->id]));
        $this->assertDatabaseRefuses(fn () => DB::table('skills')->where('id', $excel->id)->update(['external_scheme' => 'esco']));
        $this->assertDatabaseRefuses(fn () => DB::table('skills')->where('id', $excel->id)->update(['skill_type' => 'soft']));

        DB::table('skills')->where('id', $excel->id)->update(['status' => 'retired', 'replaced_by_skill_id' => $sheets->id]);
        $this->assertSame($sheets->id, $excel->fresh()->replaced_by_skill_id);
    }

    public function test_search_matches_names_and_aliases_and_returns_active_skills_only(): void
    {
        $this->actingAs($this->youth());

        $this->getJson('/api/v1/reference/skills?search=excel')->assertOk()
            ->assertJsonPath('data.0.name', 'Microsoft Excel');

        $res = $this->getJson('/api/v1/reference/skills?search=ms%20word')->assertOk();
        $this->assertSame('Microsoft Word', $res->json('data.0.name'));
        $this->assertSame('MS Word', $res->json('data.0.matched_alias'));

        $this->getJson('/api/v1/reference/skills?search=PYTHON')->assertOk()->assertJsonPath('data.0.name', 'Python')
            ->assertJsonPath('data.0.category.name', 'Digital and ICT')->assertJsonPath('data.0.matched_alias', null);

        Skill::where('slug', 'python')->update(['status' => 'retired']);
        Skill::where('slug', 'java')->update(['status' => 'inactive']);
        $names = collect($this->getJson('/api/v1/reference/skills?search=py')->json('data'))->pluck('name');
        $this->assertNotContains('Python', $names);
        $this->assertNotContains('Java', collect($this->getJson('/api/v1/reference/skills?search=java')->json('data'))->pluck('name'));
    }

    public function test_search_ranks_exact_and_prefix_matches_first_and_filters_by_category(): void
    {
        $this->actingAs($this->youth());
        $names = collect($this->getJson('/api/v1/reference/skills?search=data')->json('data'))->pluck('name')->all();
        $this->assertSame('Data analysis', $names[0]);
        $this->assertLessThan(array_search('Mobile data collection tools', $names, true), array_search('Data entry', $names, true));

        $category = SkillCategory::where('slug', 'transport-logistics')->value('id');
        $byCategory = $this->getJson("/api/v1/reference/skills?category={$category}&limit=20")->assertOk()->json('data');
        $this->assertNotEmpty($byCategory);
        $this->assertSame(['Transport, logistics and supply chain'], collect($byCategory)->pluck('category.name')->unique()->values()->all());
    }

    public function test_search_validation_limits_and_wildcards(): void
    {
        $this->actingAs($this->youth());
        $this->getJson('/api/v1/reference/skills?search=a')->assertUnprocessable()->assertJsonValidationErrors('search');
        $this->getJson('/api/v1/reference/skills')->assertUnprocessable();
        $this->getJson('/api/v1/reference/skills?search=data&limit=21')->assertUnprocessable()->assertJsonValidationErrors('limit');
        $this->assertLessThanOrEqual(20, count($this->getJson('/api/v1/reference/skills?search=an')->json('data')));
        // LIKE wildcards never reach the query: normalisation removes them, leaving too little to search.
        $this->getJson('/api/v1/reference/skills?search=%25%25')->assertUnprocessable()->assertJsonValidationErrors('search');
        $this->getJson('/api/v1/reference/skills?search=__')->assertUnprocessable()->assertJsonValidationErrors('search');
        $this->getJson('/api/v1/reference/skills?search=ex%25')->assertOk();
    }

    public function test_categories_endpoint_and_access(): void
    {
        $this->getJson('/api/v1/reference/skills?search=excel')->assertUnauthorized();
        $this->getJson('/api/v1/reference/skill-categories')->assertUnauthorized();

        $this->actingAs($this->youth());
        $res = $this->getJson('/api/v1/reference/skill-categories')->assertOk()->assertJsonCount(13, 'data');
        $this->assertNotEmpty($res->json('data.0.description'));
    }

    public function test_search_is_rate_limited(): void
    {
        $this->actingAs($this->youth());
        for ($i = 0; $i < 60; $i++) {
            $this->getJson('/api/v1/reference/skills?search=ex')->assertOk();
        }
        $this->getJson('/api/v1/reference/skills?search=ex')->assertTooManyRequests();
    }

    private function assertDatabaseRefuses(callable $write): void
    {
        try {
            DB::transaction($write);
            $this->fail('The database accepted an invalid write');
        } catch (QueryException $e) {
            $this->assertContains($e->getCode(), ['23505', '23514', '23503'], $e->getMessage());
        }
    }
}
