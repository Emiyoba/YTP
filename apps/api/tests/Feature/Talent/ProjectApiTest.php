<?php

namespace Tests\Feature\Talent;

use App\Modules\Audit\Models\AuditLog;
use App\Modules\Talent\Models\TalentProject;
use App\Modules\Talent\Support\MonthDate;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;

/** Projects (D-084): CRUD, types, optional Stage 3 dates, https-only URLs, ordering, limits, audit. */
class ProjectApiTest extends TalentTestCase
{
    /** @param  array<string, mixed>  $overrides */
    private function project(array $overrides = []): array
    {
        return array_merge([
            'type' => 'academic',
            'title' => 'Water point mapping app',
            'role' => 'Lead developer',
            'description' => 'Mapped boreholes in Chongwe with a student team.',
            'start_date' => '2023-02',
            'end_date' => '2023-11',
            'url' => 'https://example.org/water-points',
        ], $overrides);
    }

    private function add(array $overrides = []): TestResponse
    {
        return $this->postJson('/api/v1/me/talent/projects', $this->project($overrides));
    }

    private static function month(int $offset): string
    {
        return MonthDate::thisMonth()->addMonths($offset)->format('Y-m');
    }

    public function test_records_can_be_added_listed_updated_and_deleted(): void
    {
        $this->actingAs($this->youth());

        $id = $this->add()->assertCreated()
            ->assertJsonPath('data.title', 'Water point mapping app')
            ->assertJsonPath('data.url', 'https://example.org/water-points')
            ->assertJsonMissingPath('data.verification')
            ->json('data.id');

        $this->getJson('/api/v1/me/talent/projects')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('limit', 30);
        $this->patchJson("/api/v1/me/talent/projects/{$id}", ['role' => 'Tester'])->assertOk()
            ->assertJsonPath('data.role', 'Tester')->assertJsonPath('data.title', 'Water point mapping app');
        $this->deleteJson("/api/v1/me/talent/projects/{$id}")->assertNoContent();
        $this->assertSame(0, TalentProject::count());
    }

    public function test_all_five_types_are_accepted(): void
    {
        $this->actingAs($this->youth());
        foreach (['academic', 'practical', 'research', 'achievement', 'other'] as $type) {
            $this->add(['type' => $type])->assertCreated();
        }
        $this->add(['type' => 'hobby'])->assertJsonValidationErrors('type');
    }

    public function test_only_title_and_type_are_required(): void
    {
        $this->actingAs($this->youth());
        $this->postJson('/api/v1/me/talent/projects', ['type' => 'achievement', 'title' => 'Provincial debate winner'])
            ->assertCreated()->assertJsonPath('data.start_date', null)->assertJsonPath('data.url', null);
    }

    /** @return array<string, array{string|null, bool}> */
    public static function urls(): array
    {
        return [
            'https' => ['https://github.com/someone/project', true],
            'none' => [null, true],
            'http' => ['http://example.org', false],
            'javascript' => ['javascript:alert(1)', false],
            'data' => ['data:text/html,<script>alert(1)</script>', false],
            'ftp' => ['ftp://example.org/file', false],
            'no scheme' => ['example.org', false],
            'https without host' => ['https://', false],
            'too long' => ['https://example.org/'.str_repeat('a', 2030), false],
        ];
    }

    #[DataProvider('urls')]
    public function test_urls_are_https_only(?string $url, bool $valid): void
    {
        $this->actingAs($this->youth());
        $response = $this->add(['url' => $url]);
        $valid ? $response->assertCreated() : $response->assertJsonValidationErrors('url');
    }

    public function test_the_server_never_fetches_the_url(): void
    {
        Http::fake();
        $this->actingAs($this->youth());
        $this->add()->assertCreated();
        Http::assertNothingSent();
    }

    /** @return array<string, array{array<string, mixed>, bool}> */
    public static function dateCases(): array
    {
        return [
            'no dates' => [['start_date' => null, 'end_date' => null], true],
            'start only (ongoing)' => [['start_date' => '2023-01', 'end_date' => null], true],
            'end without start' => [['start_date' => null, 'end_date' => '2023-01'], false],
            'end before start' => [['start_date' => '2023-05', 'end_date' => '2023-04'], false],
            'end this month' => [['start_date' => '2023-01', 'end_date' => 'FUTURE+0'], true],
            'end in the future' => [['start_date' => '2023-01', 'end_date' => 'FUTURE+1'], false],
            'start 1950-01' => [['start_date' => '1950-01', 'end_date' => null], true],
            'start 1949-12' => [['start_date' => '1949-12', 'end_date' => null], false],
            'start 12 months ahead' => [['start_date' => 'FUTURE+12', 'end_date' => null], true],
            'start 13 months ahead' => [['start_date' => 'FUTURE+13', 'end_date' => null], false],
            'bad format' => [['start_date' => '2023-1', 'end_date' => null], false],
        ];
    }

    #[DataProvider('dateCases')]
    public function test_the_stage_3_date_rule_for_optional_dates(array $overrides, bool $valid): void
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
            'short title' => [['title' => 'A'], 'title'],
            'long title' => [['title' => str_repeat('a', 151)], 'title'],
            'long role' => [['role' => str_repeat('a', 101)], 'role'],
            'long description' => [['description' => str_repeat('a', 1001)], 'description'],
        ];
    }

    #[DataProvider('invalidFields')]
    public function test_field_validation(array $overrides, string $field): void
    {
        $this->actingAs($this->youth());
        $this->add($overrides)->assertJsonValidationErrors($field);
        $this->assertSame(0, TalentProject::count());
    }

    public function test_the_database_enforces_type_url_and_date_rules_too(): void
    {
        $user = $this->youth();
        $insert = fn (array $o) => DB::transaction(fn () => DB::table('talent_projects')->insert(array_merge([
            'id' => (string) Str::uuid(), 'user_id' => $user->id, 'type' => 'practical', 'title' => 'Solar dryer',
        ], $o)));

        $insert([]); // valid
        foreach ([
            'unknown type' => ['type' => 'hobby'],
            'http url' => ['url' => 'http://example.org'],
            'javascript url' => ['url' => 'javascript:alert(1)'],
            'end without start' => ['end_date' => '2023-01-01'],
            'end before start' => ['start_date' => '2023-05-01', 'end_date' => '2023-04-01'],
            'before 1950' => ['start_date' => '1949-12-01'],
            'not first of month' => ['start_date' => '2023-01-15'],
            'short title' => ['title' => 'A'],
        ] as $case => $override) {
            try {
                $insert($override);
                $this->fail("Database accepted: {$case}");
            } catch (QueryException) {
            }
        }
        $this->assertSame(1, TalentProject::count());
    }

    public function test_owner_and_position_sent_by_a_client_are_ignored(): void
    {
        $user = $this->youth();
        $this->actingAs($user);
        $id = $this->add(['user_id' => $this->youth()->id, 'position' => 7])->json('data.id');
        $record = TalentProject::findOrFail($id);
        $this->assertSame($user->id, $record->user_id);
        $this->assertSame(0, $record->position);
    }

    public function test_reorder_and_limit(): void
    {
        $user = $this->youth();
        $this->actingAs($user);
        $a = $this->add(['title' => 'First'])->json('data.id');
        $b = $this->add(['title' => 'Second'])->json('data.id');
        $this->putJson('/api/v1/me/talent/projects/order', ['ids' => [$b, $a]])->assertOk()->assertJsonPath('data.*.title', ['Second', 'First']);
        $this->putJson('/api/v1/me/talent/projects/order', ['ids' => [$b]])->assertUnprocessable();

        for ($i = 2; $i < 30; $i++) {
            DB::table('talent_projects')->insert(['id' => (string) Str::uuid(), 'user_id' => $user->id, 'type' => 'other',
                'title' => "Project {$i}", 'position' => $i, 'created_at' => now(), 'updated_at' => now()]);
        }
        $this->add()->assertUnprocessable()->assertJsonValidationErrors('limit');
        $this->assertSame(30, TalentProject::count());
    }

    public function test_audit_entries_contain_field_names_and_ids_but_never_values(): void
    {
        $this->actingAs($this->youth());
        $id = $this->add()->json('data.id');
        $this->patchJson("/api/v1/me/talent/projects/{$id}", ['url' => 'https://example.org/new-secret-path']);
        $this->deleteJson("/api/v1/me/talent/projects/{$id}");

        $logs = AuditLog::where('action', 'like', 'talent.project_%')->orderBy('created_at')->get();
        $this->assertSame(['talent.project_added', 'talent.project_updated', 'talent.project_deleted'], $logs->pluck('action')->all());
        $this->assertSame(['url'], $logs[1]->metadata['fields']);
        $json = json_encode($logs->toArray());
        foreach (['Water point', 'Chongwe', 'example.org', 'new-secret-path', 'Lead developer'] as $value) {
            $this->assertStringNotContainsString($value, $json);
        }
    }

    public function test_projects_are_not_a_profile_completion_item(): void
    {
        $this->actingAs($this->youth());
        $this->add()->assertCreated();
        $this->getJson('/api/v1/me/talent/completeness')->assertOk()->assertJsonCount(8, 'items');
    }
}
