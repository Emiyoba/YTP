<?php

namespace Tests\Feature\Talent;

use App\Modules\Audit\Models\AuditLog;
use App\Modules\Talent\Models\Country;
use App\Modules\Talent\Models\TalentEducation;
use App\Modules\Talent\Support\MonthDate;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;

/** Education records (D-048, D-051): CRUD, ordering, status/date rules. */
class EducationApiTest extends TalentTestCase
{
    /** @param  array<string, mixed>  $overrides */
    private function education(array $overrides = []): array
    {
        return array_merge([
            'level' => 'bachelors',
            'institution_name' => 'University of Zambia',
            'qualification' => 'Bachelor of Science in Statistics',
            'field_of_study' => 'Statistics',
            'country_id' => Country::where('iso_alpha2', 'ZM')->value('id'),
            'location' => 'Lusaka',
            'start_date' => '2019-01',
            'end_date' => '2023-01',
            'status' => 'completed',
            'grade' => 'Merit',
            'description' => 'Final project on maternal health data.',
        ], $overrides);
    }

    private function add(array $overrides = []): TestResponse
    {
        return $this->postJson('/api/v1/me/talent/education', $this->education($overrides));
    }

    private static function month(int $offset): string
    {
        return MonthDate::thisMonth()->addMonths($offset)->format('Y-m');
    }

    public function test_records_can_be_added_listed_updated_and_deleted(): void
    {
        $this->actingAs($this->youth());

        $id = $this->add()->assertCreated()
            ->assertJsonPath('data.qualification', 'Bachelor of Science in Statistics')
            ->assertJsonPath('data.start_date', '2019-01')
            ->assertJsonPath('data.country.iso_alpha2', 'ZM')
            ->assertJsonPath('data.verification', ['status' => 'self_declared', 'label' => 'Self-declared'])
            ->assertJsonPath('completeness.items.7.done', true)
            ->json('data.id');

        $this->getJson('/api/v1/me/talent/education')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('limit', 20);

        $this->patchJson("/api/v1/me/talent/education/{$id}", $this->education(['grade' => 'Distinction']))
            ->assertOk()->assertJsonPath('data.grade', 'Distinction');

        $this->deleteJson("/api/v1/me/talent/education/{$id}")->assertNoContent();
        $this->getJson('/api/v1/me/talent/education')->assertJsonCount(0, 'data');
        $this->assertSame(0, TalentEducation::count());
    }

    public function test_country_is_optional(): void
    {
        $this->actingAs($this->youth());
        $this->add(['country_id' => null, 'location' => null])->assertCreated()->assertJsonPath('data.country', null);
    }

    public function test_inactive_countries_cannot_be_newly_chosen(): void
    {
        $this->actingAs($this->youth());
        $kenya = Country::where('iso_alpha2', 'KE')->first();
        $kenya->update(['status' => 'retired']);

        $this->add(['country_id' => $kenya->id])->assertJsonValidationErrors('country_id');
    }

    /** @return array<string, array{array<string, mixed>, bool}> */
    public static function statusDateCases(): array
    {
        return [
            'currently studying, no end date' => [['status' => 'in_progress', 'end_date' => null], true],
            'currently studying, future expected end' => [['status' => 'in_progress', 'start_date' => '2024-01', 'end_date' => 'FUTURE+6'], true],
            'completed without end date' => [['status' => 'completed', 'end_date' => null], false],
            'awaiting results without end date' => [['status' => 'awaiting_results', 'end_date' => null], false],
            'discontinued without end date' => [['status' => 'discontinued', 'end_date' => null], false],
            'completed with future end date' => [['status' => 'completed', 'end_date' => 'FUTURE+1'], false],
            'awaiting results with future end date' => [['status' => 'awaiting_results', 'end_date' => 'FUTURE+1'], false],
            'discontinued with future end date' => [['status' => 'discontinued', 'end_date' => 'FUTURE+1'], false],
            'completed this month' => [['status' => 'completed', 'start_date' => '2020-01', 'end_date' => 'FUTURE+0'], true],
            'start equals end' => [['start_date' => '2022-06', 'end_date' => '2022-06'], true],
            'end one month before start' => [['start_date' => '2022-06', 'end_date' => '2022-05'], false],
            'start 1950-01' => [['start_date' => '1950-01', 'end_date' => '1954-01'], true],
            'start 1949-12' => [['start_date' => '1949-12', 'end_date' => '1954-01'], false],
            'start 12 months ahead' => [['status' => 'in_progress', 'start_date' => 'FUTURE+12', 'end_date' => null], true],
            'start 13 months ahead' => [['status' => 'in_progress', 'start_date' => 'FUTURE+13', 'end_date' => null], false],
            'bad month format' => [['start_date' => '2022-13'], false],
            'day precision rejected' => [['start_date' => '2022-01-15'], false],
        ];
    }

    #[DataProvider('statusDateCases')]
    public function test_status_and_date_rules(array $overrides, bool $valid): void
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
            'unknown level' => [['level' => 'phd'], 'level'],
            'unknown status' => [['status' => 'paused'], 'status'],
            'short institution' => [['institution_name' => 'U'], 'institution_name'],
            'long institution' => [['institution_name' => str_repeat('a', 151)], 'institution_name'],
            'missing qualification' => [['qualification' => null], 'qualification'],
            'long field of study' => [['field_of_study' => str_repeat('a', 121)], 'field_of_study'],
            'long location' => [['location' => str_repeat('a', 101)], 'location'],
            'long grade' => [['grade' => str_repeat('a', 51)], 'grade'],
            'long description' => [['description' => str_repeat('a', 1001)], 'description'],
            'bad country id' => [['country_id' => 'zambia'], 'country_id'],
        ];
    }

    #[DataProvider('invalidFields')]
    public function test_field_validation(array $overrides, string $field): void
    {
        $this->actingAs($this->youth());
        $this->add($overrides)->assertJsonValidationErrors($field);
        $this->assertSame(0, TalentEducation::count());
    }

    public function test_the_database_enforces_status_and_date_rules_too(): void
    {
        $user = $this->youth();
        $insert = fn (array $o) => DB::transaction(fn () => DB::table('talent_education')->insert(array_merge([
            'id' => (string) Str::uuid(), 'user_id' => $user->id, 'level' => 'diploma',
            'institution_name' => 'Evelyn Hone College', 'qualification' => 'Diploma in Journalism',
            'start_date' => '2020-01-01', 'end_date' => '2022-01-01', 'status' => 'completed',
        ], $o)));

        $insert(['status' => 'in_progress', 'end_date' => null]); // valid
        foreach ([
            'completed without end' => ['end_date' => null],
            'end before start' => ['end_date' => '2019-12-01'],
            'before 1950' => ['start_date' => '1949-12-01'],
            'not first of month' => ['start_date' => '2020-01-15'],
            'unknown status' => ['status' => 'paused'],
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
        $this->assertSame(1, TalentEducation::count());
    }

    public function test_verification_fields_sent_by_a_client_are_ignored(): void
    {
        $user = $this->youth();
        $this->actingAs($user);

        $id = $this->add(['verification_status' => 'verified', 'verified_by' => $user->id, 'position' => 9, 'user_id' => $this->youth()->id])
            ->assertCreated()->json('data.id');
        $record = TalentEducation::findOrFail($id);

        $this->assertSame('self_declared', $record->verification_status);
        $this->assertSame($user->id, $record->user_id);
        $this->assertSame(0, $record->position);

        $this->patchJson("/api/v1/me/talent/education/{$id}", $this->education(['verification_status' => 'verified']))->assertOk();
        $this->assertSame('self_declared', $record->fresh()->verification_status);
    }

    public function test_records_keep_their_order_and_reorder_needs_the_exact_set(): void
    {
        $user = $this->youth();
        $this->actingAs($user);
        $a = $this->add(['qualification' => 'First'])->json('data.id');
        $b = $this->add(['qualification' => 'Second'])->json('data.id');
        $c = $this->add(['qualification' => 'Third'])->json('data.id');

        $this->putJson('/api/v1/me/talent/education/order', ['ids' => [$c, $a, $b]])->assertOk()
            ->assertJsonPath('data.*.qualification', ['Third', 'First', 'Second']);

        foreach ([
            'partial' => [$c, $a],
            'duplicate' => [$c, $a, $a],
            'extra' => [$c, $a, $b, (string) Str::uuid()],
            'empty' => [],
        ] as $case => $ids) {
            $this->putJson('/api/v1/me/talent/education/order', ['ids' => $ids])->assertUnprocessable();
        }

        // Deleting renumbers the rest.
        $this->deleteJson("/api/v1/me/talent/education/{$a}")->assertNoContent();
        $this->assertSame([0, 1], TalentEducation::where('user_id', $user->id)->orderBy('position')->pluck('position')->all());
    }

    public function test_at_most_twenty_records(): void
    {
        $user = $this->youth();
        $this->actingAs($user);
        for ($i = 0; $i < 20; $i++) {
            DB::table('talent_education')->insert(['id' => (string) Str::uuid(), 'user_id' => $user->id, 'level' => 'other',
                'institution_name' => "Institution {$i}", 'qualification' => 'Course', 'start_date' => '2020-01-01',
                'status' => 'in_progress', 'position' => $i, 'created_at' => now(), 'updated_at' => now()]);
        }

        $this->add()->assertUnprocessable()->assertJsonValidationErrors('limit');
    }

    public function test_audit_entries_contain_field_names_and_ids_but_never_values(): void
    {
        $this->actingAs($this->youth());
        $id = $this->add()->json('data.id');
        $this->patchJson("/api/v1/me/talent/education/{$id}", $this->education(['grade' => 'Distinction']));
        $this->deleteJson("/api/v1/me/talent/education/{$id}");

        $logs = AuditLog::where('action', 'like', 'talent.education_%')->orderBy('created_at')->get();
        $this->assertSame(['talent.education_added', 'talent.education_updated', 'talent.education_deleted'], $logs->pluck('action')->all());
        $this->assertSame(['grade'], $logs[1]->metadata['fields']);
        $json = json_encode($logs->toArray());
        foreach (['University of Zambia', 'Distinction', 'Merit', 'Statistics', 'maternal'] as $value) {
            $this->assertStringNotContainsString($value, $json);
        }
    }

    public function test_text_is_stored_as_plain_text(): void
    {
        $this->actingAs($this->youth());
        $this->add(['description' => "  Line one\r\nLine two\x07  "])->assertCreated()
            ->assertJsonPath('data.description', "Line one\nLine two");
    }
}
