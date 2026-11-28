<?php

namespace Tests\Feature\Talent;

use App\Modules\Audit\Models\AuditLog;
use App\Modules\Talent\Models\TalentCertification;
use App\Modules\Talent\Support\MonthDate;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;

/** Certifications (D-048, D-051): optional, HTTPS-only links never fetched. */
class CertificationApiTest extends TalentTestCase
{
    /** @param  array<string, mixed>  $overrides */
    private function cert(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Google Data Analytics Certificate',
            'issuer' => 'Coursera',
            'issued_on' => '2024-03',
            'expires_on' => null,
            'credential_id' => 'ABC-123',
            'credential_url' => 'https://www.example.org/verify/ABC-123',
        ], $overrides);
    }

    private function add(array $overrides = []): TestResponse
    {
        return $this->postJson('/api/v1/me/talent/certifications', $this->cert($overrides));
    }

    public function test_certifications_can_be_added_updated_reordered_and_deleted(): void
    {
        $this->actingAs($this->youth());
        $a = $this->add()->assertCreated()
            ->assertJsonPath('data.verification.label', 'Self-declared')
            ->assertJsonPath('data.is_expired', false)
            ->json('data.id');
        $b = $this->add(['name' => 'First Aid'])->json('data.id');

        $this->patchJson("/api/v1/me/talent/certifications/{$a}", $this->cert(['credential_id' => 'XYZ']))
            ->assertOk()->assertJsonPath('data.credential_id', 'XYZ');
        $this->putJson('/api/v1/me/talent/certifications/order', ['ids' => [$b, $a]])->assertOk()
            ->assertJsonPath('data.0.name', 'First Aid');
        $this->putJson('/api/v1/me/talent/certifications/order', ['ids' => [$b]])->assertUnprocessable();
        $this->deleteJson("/api/v1/me/talent/certifications/{$b}")->assertNoContent();

        $this->getJson('/api/v1/me/talent/certifications')->assertJsonCount(1, 'data')->assertJsonPath('limit', 50);
    }

    public function test_certifications_do_not_count_towards_completion(): void
    {
        $this->actingAs($this->youth());
        $this->add()->assertCreated()
            ->assertJsonPath('completeness.total', 8)
            ->assertJsonPath('completeness.completed', 0);
    }

    /** @return array<string, array{array<string, mixed>, bool}> */
    public static function dateCases(): array
    {
        return [
            'no dates' => [['issued_on' => null, 'expires_on' => null], true],
            'expiry equals issue' => [['issued_on' => '2024-03', 'expires_on' => '2024-03'], true],
            'expiry before issue' => [['issued_on' => '2024-03', 'expires_on' => '2024-02'], false],
            'future expiry' => [['issued_on' => '2024-03', 'expires_on' => 'FUTURE+24'], true],
            'issue in the future' => [['issued_on' => 'FUTURE+1'], false],
            'issue 1949-12' => [['issued_on' => '1949-12'], false],
            'issue 1950-01' => [['issued_on' => '1950-01'], true],
        ];
    }

    #[DataProvider('dateCases')]
    public function test_date_rules(array $overrides, bool $valid): void
    {
        foreach ($overrides as $key => $value) {
            if (is_string($value) && str_starts_with($value, 'FUTURE+')) {
                $overrides[$key] = MonthDate::thisMonth()->addMonths((int) substr($value, 7))->format('Y-m');
            }
        }
        $this->actingAs($this->youth());
        $response = $this->add($overrides);
        $valid ? $response->assertCreated() : $response->assertUnprocessable();
    }

    /** @return array<string, array{string, bool}> */
    public static function urls(): array
    {
        return [
            'https' => ['https://credentials.example.org/abc', true],
            'http' => ['http://credentials.example.org/abc', false],
            'javascript' => ['javascript:alert(1)', false],
            'data' => ['data:text/html,<script>alert(1)</script>', false],
            'no scheme' => ['credentials.example.org/abc', false],
            'too long' => ['https://example.org/'.str_repeat('a', 2030), false],
        ];
    }

    #[DataProvider('urls')]
    public function test_credential_url_must_be_https(string $url, bool $valid): void
    {
        $this->actingAs($this->youth());
        $response = $this->add(['credential_url' => $url]);
        $valid ? $response->assertCreated() : $response->assertJsonValidationErrors('credential_url');
    }

    public function test_the_credential_url_is_never_fetched(): void
    {
        Http::fake();
        Http::preventStrayRequests();
        $this->actingAs($this->youth());

        $id = $this->add()->assertCreated()->json('data.id');
        $this->getJson('/api/v1/me/talent/certifications')->assertOk();
        $this->patchJson("/api/v1/me/talent/certifications/{$id}", $this->cert())->assertOk();

        Http::assertNothingSent();
    }

    public function test_expired_label_comes_from_the_expiry_date_only(): void
    {
        $this->actingAs($this->youth());
        $lastMonth = MonthDate::thisMonth()->subMonth()->format('Y-m');
        $thisMonth = MonthDate::thisMonth()->format('Y-m');

        $this->add(['issued_on' => '2020-01', 'expires_on' => $lastMonth])->assertJsonPath('data.is_expired', true);
        $this->add(['issued_on' => '2020-01', 'expires_on' => $thisMonth])->assertJsonPath('data.is_expired', false);
        $this->add(['expires_on' => null])->assertJsonPath('data.is_expired', false);
    }

    public function test_the_database_enforces_dates_https_and_self_declared(): void
    {
        $user = $this->youth();
        $insert = fn (array $o) => DB::transaction(fn () => DB::table('talent_certifications')->insert(array_merge([
            'id' => (string) Str::uuid(), 'user_id' => $user->id, 'name' => 'First Aid', 'issuer' => 'Red Cross',
        ], $o)));

        foreach ([
            'expiry before issue' => ['issued_on' => '2024-03-01', 'expires_on' => '2024-02-01'],
            'http link' => ['credential_url' => 'http://example.org'],
            'javascript link' => ['credential_url' => 'javascript:alert(1)'],
            'issue before 1950' => ['issued_on' => '1949-12-01'],
            'not first of month' => ['issued_on' => '2024-03-15'],
            'verified' => ['verification_status' => 'verified'],
            'verified_at set' => ['verified_at' => now()],
        ] as $case => $override) {
            try {
                $insert($override);
                $this->fail("Database accepted: {$case}");
            } catch (QueryException) {
            }
        }
        $this->assertSame(0, TalentCertification::count());
    }

    public function test_verification_fields_are_ignored_and_limit_is_fifty(): void
    {
        $user = $this->youth();
        $this->actingAs($user);
        $id = $this->add(['verification_status' => 'verified'])->json('data.id');
        $this->assertSame('self_declared', TalentCertification::findOrFail($id)->verification_status);

        for ($i = 1; $i < 50; $i++) {
            DB::table('talent_certifications')->insert(['id' => (string) Str::uuid(), 'user_id' => $user->id,
                'name' => "Course {$i}", 'issuer' => 'Issuer', 'position' => $i, 'created_at' => now(), 'updated_at' => now()]);
        }
        $this->add()->assertJsonValidationErrors('limit');
    }

    public function test_audit_entries_never_contain_values(): void
    {
        $this->actingAs($this->youth());
        $id = $this->add()->json('data.id');
        $this->patchJson("/api/v1/me/talent/certifications/{$id}", $this->cert(['credential_id' => 'NEW-999']));

        $json = json_encode(AuditLog::where('action', 'like', 'talent.certification_%')->get()->toArray());
        foreach (['Coursera', 'ABC-123', 'NEW-999', 'example.org'] as $value) {
            $this->assertStringNotContainsString($value, $json);
        }
    }
}
