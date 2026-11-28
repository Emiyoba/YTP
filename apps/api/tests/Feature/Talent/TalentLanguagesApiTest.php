<?php

namespace Tests\Feature\Talent;

use App\Modules\Audit\Models\AuditLog;
use App\Modules\Talent\Models\Language;
use App\Modules\Talent\Models\TalentLanguage;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/** Stage 4.1 criterion 6: languages, reference or custom, spoken or signed (D-058, D-065, D-069, D-071). */
class TalentLanguagesApiTest extends TalentTestCase
{
    private function languageId(string $slug): string
    {
        return Language::where('slug', $slug)->value('id');
    }

    public function test_reference_and_custom_languages_are_usable_immediately(): void
    {
        $this->actingAs($this->youth());

        $this->postJson('/api/v1/me/talent/languages', ['language_id' => $this->languageId('english'), 'level' => 'fluent', 'written' => 'fluent'])
            ->assertCreated()->assertJsonPath('data.name', 'English')->assertJsonPath('data.source', 'catalogue')
            ->assertJsonPath('data.mode', 'spoken')->assertJsonPath('data.is_first_language', false)
            ->assertJsonPath('data.verification.label', 'Self-declared');

        $this->postJson('/api/v1/me/talent/languages', ['custom_name' => 'Zambian Sign Language', 'mode' => 'signed', 'level' => 'fluent', 'written' => 'none', 'is_first_language' => true])
            ->assertCreated()->assertJsonPath('data.name', 'Zambian Sign Language')->assertJsonPath('data.source', 'custom')
            ->assertJsonPath('data.mode', 'signed')->assertJsonPath('data.is_first_language', true);

        $this->postJson('/api/v1/me/talent/languages', ['custom_name' => 'Lamba', 'level' => 'intermediate', 'written' => 'basic', 'is_first_language' => true])->assertCreated();

        $list = $this->getJson('/api/v1/me/talent/languages')->assertOk()->assertJsonPath('limit', 15)->json('data');
        $this->assertSame(['English', 'Zambian Sign Language', 'Lamba'], collect($list)->pluck('name')->all());
        $this->assertSame(2, collect($list)->where('is_first_language', true)->count(), 'several first languages');
    }

    public function test_exactly_one_of_reference_language_or_custom_name(): void
    {
        $user = $this->youth();
        $this->actingAs($user);
        $this->postJson('/api/v1/me/talent/languages', ['level' => 'basic', 'written' => 'none'])->assertUnprocessable()->assertJsonValidationErrors(['language_id', 'custom_name']);
        $this->postJson('/api/v1/me/talent/languages', ['language_id' => $this->languageId('bemba'), 'custom_name' => 'Bemba', 'level' => 'basic', 'written' => 'none'])
            ->assertUnprocessable()->assertJsonValidationErrors('language_id');
        $this->assertDatabaseRefuses(fn () => DB::table('talent_languages')->insert(['id' => (string) str()->uuid(), 'user_id' => $user->id, 'level' => 'basic', 'written' => 'none']));
        $this->assertDatabaseRefuses(fn () => DB::table('talent_languages')->insert(['id' => (string) str()->uuid(), 'user_id' => $user->id, 'language_id' => $this->languageId('bemba'), 'custom_name' => 'Bemba', 'custom_key' => 'bemba', 'level' => 'basic', 'written' => 'none']));
    }

    public function test_levels_and_mode_are_validated_in_the_api_and_the_database(): void
    {
        $user = $this->youth();
        $this->actingAs($user);
        $base = ['custom_name' => 'Lamba', 'level' => 'basic', 'written' => 'none'];
        $this->postJson('/api/v1/me/talent/languages', ['level' => 'native'] + $base)->assertUnprocessable()->assertJsonValidationErrors('level');
        $this->postJson('/api/v1/me/talent/languages', ['written' => 'conversational'] + $base)->assertUnprocessable()->assertJsonValidationErrors('written');
        $this->postJson('/api/v1/me/talent/languages', ['mode' => 'written'] + $base)->assertUnprocessable()->assertJsonValidationErrors('mode');
        $this->postJson('/api/v1/me/talent/languages', ['custom_name' => 'Lamba', 'written' => 'none'])->assertUnprocessable()->assertJsonValidationErrors('level');

        foreach (['mode' => 'written', 'level' => 'native', 'written' => 'conversational'] as $column => $bad) {
            $this->assertDatabaseRefuses(fn () => DB::table('talent_languages')->insert(array_merge(
                ['id' => (string) str()->uuid(), 'user_id' => $user->id, 'custom_name' => 'Tumbuka', 'custom_key' => 'tumbuka', 'mode' => 'spoken', 'level' => 'basic', 'written' => 'none'],
                [$column => $bad]
            )));
        }
    }

    public function test_only_active_reference_languages_and_no_duplicates(): void
    {
        $user = $this->youth();
        $this->actingAs($user);
        Language::where('slug', 'portuguese')->update(['status' => 'inactive']);
        $this->postJson('/api/v1/me/talent/languages', ['language_id' => $this->languageId('portuguese'), 'level' => 'basic', 'written' => 'basic'])
            ->assertUnprocessable()->assertJsonValidationErrors('language_id');
        // Still describable in the user's own words.
        $this->postJson('/api/v1/me/talent/languages', ['custom_name' => 'Portuguese', 'level' => 'basic', 'written' => 'basic'])->assertCreated();

        $this->postJson('/api/v1/me/talent/languages', ['language_id' => $this->languageId('bemba'), 'level' => 'fluent', 'written' => 'basic'])->assertCreated();
        $this->postJson('/api/v1/me/talent/languages', ['language_id' => $this->languageId('bemba'), 'level' => 'basic', 'written' => 'basic'])->assertUnprocessable()->assertJsonValidationErrors('language_id');
        $this->postJson('/api/v1/me/talent/languages', ['custom_name' => ' portuguese ', 'level' => 'basic', 'written' => 'basic'])->assertUnprocessable()->assertJsonValidationErrors('custom_name');

        $this->assertDatabaseRefuses(fn () => DB::table('talent_languages')->insert(['id' => (string) str()->uuid(), 'user_id' => $user->id, 'language_id' => $this->languageId('bemba'), 'level' => 'basic', 'written' => 'none']));
        $this->assertDatabaseRefuses(fn () => DB::table('talent_languages')->insert(['id' => (string) str()->uuid(), 'user_id' => $user->id, 'custom_name' => 'Portuguese', 'custom_key' => 'portuguese', 'level' => 'basic', 'written' => 'none']));
    }

    public function test_15_entries_in_total_with_no_separate_limit_for_custom_languages(): void
    {
        $this->actingAs($this->youth());
        for ($i = 1; $i <= 15; $i++) {
            $this->postJson('/api/v1/me/talent/languages', ['custom_name' => "Language {$i}", 'level' => 'basic', 'written' => 'none'])->assertCreated();
        }
        $this->postJson('/api/v1/me/talent/languages', ['language_id' => $this->languageId('english'), 'level' => 'basic', 'written' => 'none'])
            ->assertUnprocessable()->assertJsonValidationErrors('limit');
        $this->assertSame(15, TalentLanguage::count());
    }

    public function test_reorder_needs_the_exact_set_and_partial_updates_keep_other_fields(): void
    {
        $this->actingAs($this->youth());
        $a = $this->postJson('/api/v1/me/talent/languages', ['language_id' => $this->languageId('english'), 'level' => 'fluent', 'written' => 'fluent'])->json('data.id');
        $b = $this->postJson('/api/v1/me/talent/languages', ['custom_name' => 'Lamba', 'level' => 'fluent', 'written' => 'basic', 'is_first_language' => true])->json('data.id');

        $this->putJson('/api/v1/me/talent/languages/order', ['ids' => [$b]])->assertUnprocessable()->assertJsonValidationErrors('ids');
        $this->putJson('/api/v1/me/talent/languages/order', ['ids' => [$b, $a, $a]])->assertUnprocessable();
        $this->putJson('/api/v1/me/talent/languages/order', ['ids' => [$b, $a]])->assertOk()->assertJsonPath('data.0.name', 'Lamba');

        $this->patchJson("/api/v1/me/talent/languages/{$b}", ['written' => 'none'])->assertOk()
            ->assertJsonPath('data.written', 'none')->assertJsonPath('data.level', 'fluent')->assertJsonPath('data.is_first_language', true)->assertJsonPath('data.name', 'Lamba');
        $this->patchJson("/api/v1/me/talent/languages/{$b}", ['mode' => 'signed'])->assertOk()->assertJsonPath('data.mode', 'signed');
        $this->patchJson("/api/v1/me/talent/languages/{$a}", ['custom_name' => 'Inglish'])->assertUnprocessable()->assertJsonValidationErrors('custom_name');
        $this->deleteJson("/api/v1/me/talent/languages/{$a}")->assertNoContent();
        $this->assertSame(0, TalentLanguage::findOrFail($b)->position);
    }

    public function test_a_custom_entry_is_linked_to_the_reference_list_only_on_request(): void
    {
        $this->actingAs($this->youth());
        $id = $this->postJson('/api/v1/me/talent/languages', ['custom_name' => 'Chewa', 'level' => 'fluent', 'written' => 'intermediate'])
            ->assertCreated()->assertJsonPath('data.source', 'custom')->json('data.id');
        $nyanja = $this->languageId('nyanja');
        $this->getJson('/api/v1/me/talent/languages')->assertJsonPath('data.0.catalogue_match', ['id' => $nyanja, 'name' => 'Nyanja'])->assertJsonPath('data.0.name', 'Chewa');

        $this->patchJson("/api/v1/me/talent/languages/{$id}", ['language_id' => $this->languageId('bemba')])->assertUnprocessable();
        $this->patchJson("/api/v1/me/talent/languages/{$id}", ['language_id' => $nyanja])->assertOk()
            ->assertJsonPath('data.name', 'Nyanja')->assertJsonPath('data.source', 'catalogue')->assertJsonPath('data.level', 'fluent');
        $this->assertSame(1, AuditLog::where('action', 'talent.language_linked')->count());
    }

    public function test_audit_entries_carry_no_typed_text_or_levels(): void
    {
        $this->actingAs($this->youth());
        $id = $this->postJson('/api/v1/me/talent/languages', ['custom_name' => 'Secret family dialect', 'level' => 'fluent', 'written' => 'none'])->json('data.id');
        $this->patchJson("/api/v1/me/talent/languages/{$id}", ['level' => 'basic'])->assertOk();
        $this->deleteJson("/api/v1/me/talent/languages/{$id}")->assertNoContent();

        $entries = AuditLog::where('action', 'like', 'talent.language_%')->orderBy('id')->get();
        $this->assertSame(['talent.language_added', 'talent.language_updated', 'talent.language_deleted'], $entries->pluck('action')->all());
        foreach ($entries as $entry) {
            $json = json_encode($entry->toArray());
            $this->assertStringNotContainsString('dialect', $json);
            $this->assertStringNotContainsString('fluent', $json);
        }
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
