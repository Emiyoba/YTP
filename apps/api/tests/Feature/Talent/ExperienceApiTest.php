<?php

namespace Tests\Feature\Talent;

use App\Modules\Audit\Models\AuditLog;
use App\Modules\Talent\Models\TalentExperience;
use App\Modules\Talent\Support\MonthDate;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;

/** Experience records (D-084, D-051): CRUD, types, the Stage 3 date rule, ordering, limits, audit. */
class ExperienceApiTest extends TalentTestCase
{
    /** @param  array<string, mixed>  $overrides */
    private function experience(array $overrides = []): array
    {
        return array_merge([
            'type' => 'internship',
            'title' => 'Data Analyst Intern',
            'organisation' => 'Zambia Statistics Agency',
            'location' => 'Lusaka',
            'start_date' => '2022-01',
            'end_date' => '2022-06',
            'is_current' => false,
            'description' => 'Cleaned census tables for the provincial report.',
        ], $overrides);
    }

    private function add(array $overrides = []): TestResponse
    {
        return $this->postJson('/api/v1/me/talent/experiences', $this->experience($overrides));
    }

    private static function month(int $offset): string
    {
        return MonthDate::thisMonth()->addMonths($offset)->format('Y-m');
    }

    public function test_records_can_be_added_listed_updated_and_deleted(): void
    {
        $this->actingAs($this->youth());

        $id = $this->add()->assertCreated()
            ->assertJsonPath('data.title', 'Data Analyst Intern')
            ->assertJsonPath('data.start_date', '2022-01')
            ->assertJsonPath('data.is_current', false)
            ->assertJsonPath('data.verification', ['status' => 'self_declared', 'label' => 'Self-declared'])
            ->json('data.id');

        $this->getJson('/api/v1/me/talent/experiences')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('limit', 30);

        $this->patchJson("/api/v1/me/talent/experiences/{$id}", ['title' => 'Junior Data Analyst'])
            ->assertOk()->assertJsonPath('data.title', 'Junior Data Analyst')->assertJsonPath('data.organisation', 'Zambia Statistics Agency');

        $this->deleteJson("/api/v1/me/talent/experiences/{$id}")->assertNoContent();
        $this->getJson('/api/v1/me/talent/experiences')->assertJsonCount(0, 'data');
        $this->assertSame(0, TalentExperience::count());
    }

    public function test_all_nine_types_are_accepted_including_informal_work(): void
    {
        $this->actingAs($this->youth());
        foreach (TalentExperience::TYPES as $type) {
            $this->add(['type' => $type])->assertCreated()->assertJsonPath('data.type', $type);
        }
        $this->assertCount(9, TalentExperience::TYPES);
        $this->assertContains('informal', TalentExperience::TYPES);
    }

    public function test_profile_completion_is_unchanged_at_eight_items(): void
    {
        $this->actingAs($this->youth());
        $this->add()->assertCreated()->assertJsonCount(8, 'completeness.items');
    }

    /** @return array<string, array{array<string, mixed>, bool}> */
    public static function dateCases(): array
    {
        return [
            'current, no end date' => [['is_current' => true, 'end_date' => null], true],
            'current, future expected end' => [['is_current' => true, 'start_date' => '2024-01', 'end_date' => 'FUTURE+6'], true],
            'not current without end date' => [['is_current' => false, 'end_date' => null], false],
            'not current with future end date' => [['is_current' => false, 'end_date' => 'FUTURE+1'], false],
            'ended this month' => [['start_date' => '2020-01', 'end_date' => 'FUTURE+0'], true],
            'start equals end' => [['start_date' => '2022-06', 'end_date' => '2022-06'], true],
            'end one month before start' => [['start_date' => '2022-06', 'end_date' => '2022-05'], false],
            'start 1950-01' => [['start_date' => '1950-01', 'end_date' => '1954-01'], true],
            'start 1949-12' => [['start_date' => '1949-12', 'end_date' => '1954-01'], false],
            'start 12 months ahead' => [['is_current' => true, 'start_date' => 'FUTURE+12', 'end_date' => null], true],
            'start 13 months ahead' => [['is_current' => true, 'start_date' => 'FUTURE+13', 'end_date' => null], false],
            'bad month format' => [['start_date' => '2022-13'], false],
            'day precision rejected' => [['start_date' => '2022-01-15'], false],
            'is_current missing' => [['is_current' => null], false],
        ];
    }

    #[DataProvider('dateCases')]
    public function test_the_stage_3_date_rule(array $overrides, bool $valid): void
    {
        foreach ($overrides as $key => $value) {
            if (is_string($value) && str_starts_with($value, 'FUTURE+')) {
                $overrides[$key] = self::month((int) substr($value, 7));
            }
        }

        $this->actingAs($this->youth());
        $response = $this->add($overrides);

        $valid ? $response->assertCreated() : $response->assertUnprocessable();
    }

    /** @return array<string, array{array<string, mixed>, string}> */
    public static function invalidFields(): array
    {
        return [
            'unknown type' => [['type' => 'apprenticeship'], 'type'],
            'missing type' => [['type' => null], 'type'],
            'short title' => [['title' => 'A'], 'title'],
            'long title' => [['title' => str_repeat('a', 151)], 'title'],
            'missing organisation' => [['organisation' => null], 'organisation'],
            'long organisation' => [['organisation' => str_repeat('a', 151)], 'organisation'],
            'long location' => [['location' => str_repeat('a', 101)], 'location'],
            'long description' => [['description' => str_repeat('a', 1001)], 'description'],
            'is_current not boolean' => [['is_current' => 'sometimes'], 'is_current'],
        ];
    }

    #[DataProvider('invalidFields')]
    public function test_field_validation(array $overrides, string $field): void
    {
        $this->actingAs($this->youth());
        $this->add($overrides)->assertJsonValidationErrors($field);
        $this->assertSame(0, TalentExperience::count());
    }

    public function test_a_description_of_exactly_1000_characters_is_accepted(): void
    {
        $this->actingAs($this->youth());
        $this->add(['description' => str_repeat('a', 1000)])->assertCreated();
    }

    public function test_the_database_enforces_type_date_and_verification_rules_too(): void
    {
        $user = $this->youth();
        $insert = fn (array $o) => DB::transaction(fn () => DB::table('talent_experiences')->insert(array_merge([
            'id' => (string) Str::uuid(), 'user_id' => $user->id, 'type' => 'employment',
            'title' => 'Shop Assistant', 'organisation' => 'Kalingalinga Market',
            'start_date' => '2020-01-01', 'end_date' => '2022-01-01', 'is_current' => false,
        ], $o)));

        $insert(['is_current' => true, 'end_date' => null]); // valid
        foreach ([
            'unknown type' => ['type' => 'apprenticeship'],
            'not current without end' => ['end_date' => null],
            'end before start' => ['end_date' => '2019-12-01'],
            'before 1950' => ['start_date' => '1949-12-01'],
            'not first of month' => ['start_date' => '2020-01-15'],
            'short title' => ['title' => 'A'],
            'verified' => ['verification_status' => 'verified'],
            'verified_by set' => ['verified_by' => $user->id],
            'verification note set' => ['verification_note' => 'checked'],
        ] as $case => $override) {
            try {
                $insert($override);
                $this->fail("Database accepted: {$case}");
            } catch (QueryException) {
            }
        }
        $this->assertSame(1, TalentExperience::count());
    }

    public function test_verification_owner_and_position_sent_by_a_client_are_ignored(): void
    {
        $user = $this->youth();
        $this->actingAs($user);

        $id = $this->add(['verification_status' => 'verified', 'verified_by' => $user->id, 'position' => 9, 'user_id' => $this->youth()->id])
            ->assertCreated()->json('data.id');
        $record = TalentExperience::findOrFail($id);

        $this->assertSame('self_declared', $record->verification_status);
        $this->assertSame($user->id, $record->user_id);
        $this->assertSame(0, $record->position);

        $this->patchJson("/api/v1/me/talent/experiences/{$id}", ['verification_status' => 'verified'])->assertOk();
        $this->assertSame('self_declared', $record->fresh()->verification_status);
    }

    public function test_partial_updates_are_validated_against_the_merged_record(): void
    {
        $this->actingAs($this->youth());
        $id = $this->add(['is_current' => true, 'end_date' => null])->json('data.id');

        // Ending the current role without an end date is refused; with one it is accepted.
        $this->patchJson("/api/v1/me/talent/experiences/{$id}", ['is_current' => false])->assertJsonValidationErrors('end_date');
        $this->patchJson("/api/v1/me/talent/experiences/{$id}", ['is_current' => false, 'end_date' => '2023-01'])
            ->assertOk()->assertJsonPath('data.is_current', false)->assertJsonPath('data.description', 'Cleaned census tables for the provincial report.');

        // An explicit null clears an optional field.
        $this->patchJson("/api/v1/me/talent/experiences/{$id}", ['location' => null])->assertOk()->assertJsonPath('data.location', null);
    }

    public function test_records_keep_their_order_and_reorder_needs_the_exact_set(): void
    {
        $user = $this->youth();
        $this->actingAs($user);
        $a = $this->add(['title' => 'First'])->json('data.id');
        $b = $this->add(['title' => 'Second'])->json('data.id');
        $c = $this->add(['title' => 'Third'])->json('data.id');

        $this->putJson('/api/v1/me/talent/experiences/order', ['ids' => [$c, $a, $b]])->assertOk()
            ->assertJsonPath('data.*.title', ['Third', 'First', 'Second']);

        foreach ([
            'partial' => [$c, $a],
            'duplicate' => [$c, $a, $a],
            'extra' => [$c, $a, $b, (string) Str::uuid()],
            'empty' => [],
        ] as $ids) {
            $this->putJson('/api/v1/me/talent/experiences/order', ['ids' => $ids])->assertUnprocessable();
        }

        $this->deleteJson("/api/v1/me/talent/experiences/{$a}")->assertNoContent();
        $this->assertSame([0, 1], TalentExperience::where('user_id', $user->id)->orderBy('position')->pluck('position')->all());
    }

    public function test_at_most_thirty_records(): void
    {
        $user = $this->youth();
        $this->actingAs($user);
        for ($i = 0; $i < 30; $i++) {
            DB::table('talent_experiences')->insert(['id' => (string) Str::uuid(), 'user_id' => $user->id, 'type' => 'informal',
                'title' => "Role {$i}", 'organisation' => 'Self-employed', 'start_date' => '2020-01-01',
                'is_current' => true, 'position' => $i, 'created_at' => now(), 'updated_at' => now()]);
        }

        $this->add()->assertUnprocessable()->assertJsonValidationErrors('limit');
        $this->assertSame(30, TalentExperience::count());
    }

    public function test_audit_entries_contain_field_names_and_ids_but_never_values(): void
    {
        $this->actingAs($this->youth());
        $id = $this->add()->json('data.id');
        $this->patchJson("/api/v1/me/talent/experiences/{$id}", ['title' => 'Senior Analyst']);
        $this->putJson('/api/v1/me/talent/experiences/order', ['ids' => [$id]]);
        $this->deleteJson("/api/v1/me/talent/experiences/{$id}");

        $logs = AuditLog::where('action', 'like', 'talent.experience_%')->orderBy('created_at')->get();
        $this->assertSame(['talent.experience_added', 'talent.experience_updated', 'talent.experience_reordered', 'talent.experience_deleted'], $logs->pluck('action')->all());
        $this->assertSame(['title'], $logs[1]->metadata['fields']);
        $json = json_encode($logs->toArray());
        foreach (['Data Analyst', 'Senior Analyst', 'Statistics Agency', 'census', 'Lusaka'] as $value) {
            $this->assertStringNotContainsString($value, $json);
        }
    }

    public function test_text_is_stored_as_plain_text(): void
    {
        $this->actingAs($this->youth());
        $this->add(['description' => "  Line one\r\nLine two\x07  ", 'title' => '<b>Tutor</b>'])->assertCreated()
            ->assertJsonPath('data.description', "Line one\nLine two");
    }
}
