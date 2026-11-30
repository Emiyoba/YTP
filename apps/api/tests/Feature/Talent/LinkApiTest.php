<?php

namespace Tests\Feature\Talent;

use App\Modules\Audit\Models\AuditLog;
use App\Modules\Talent\Models\TalentLink;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;

/** Profile links (D-084): kinds, https only, label limit, 10 per user, ordering, audit. */
class LinkApiTest extends TalentTestCase
{
    private function add(array $overrides = []): TestResponse
    {
        return $this->postJson('/api/v1/me/talent/links', array_merge([
            'kind' => 'github', 'label' => 'My code', 'url' => 'https://github.com/someone',
        ], $overrides));
    }

    public function test_links_can_be_added_listed_updated_and_deleted(): void
    {
        $this->actingAs($this->youth());
        $id = $this->add()->assertCreated()->assertJsonPath('data.kind', 'github')->assertJsonPath('data.url', 'https://github.com/someone')->json('data.id');
        $this->getJson('/api/v1/me/talent/links')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('limit', 10);
        $this->patchJson("/api/v1/me/talent/links/{$id}", ['label' => 'Projects on GitHub'])->assertOk()
            ->assertJsonPath('data.label', 'Projects on GitHub')->assertJsonPath('data.kind', 'github');
        $this->deleteJson("/api/v1/me/talent/links/{$id}")->assertNoContent();
        $this->assertSame(0, TalentLink::count());
    }

    public function test_all_five_kinds_are_accepted_and_others_refused(): void
    {
        $this->actingAs($this->youth());
        foreach (['portfolio', 'linkedin', 'github', 'website', 'other'] as $kind) {
            $this->add(['kind' => $kind])->assertCreated();
        }
        $this->add(['kind' => 'tiktok'])->assertJsonValidationErrors('kind');
    }

    /** @return array<string, array{mixed, bool}> */
    public static function urls(): array
    {
        return [
            'https' => ['https://www.linkedin.com/in/someone', true],
            'missing' => [null, false],
            'http' => ['http://example.org', false],
            'javascript' => ['javascript:alert(1)', false],
            'data' => ['data:text/html,<script>alert(1)</script>', false],
            'protocol relative' => ['//example.org', false],
            'uppercase scheme' => ['HTTPS://example.org', false],
            'too long' => ['https://example.org/'.str_repeat('a', 2030), false],
        ];
    }

    #[DataProvider('urls')]
    public function test_urls_are_https_only(mixed $url, bool $valid): void
    {
        $this->actingAs($this->youth());
        $response = $this->add(['url' => $url]);
        $valid ? $response->assertCreated() : $response->assertJsonValidationErrors('url');
    }

    public function test_labels_are_required_and_at_most_80_characters(): void
    {
        $this->actingAs($this->youth());
        $this->add(['label' => null])->assertJsonValidationErrors('label');
        $this->add(['label' => str_repeat('a', 81)])->assertJsonValidationErrors('label');
        $this->add(['label' => str_repeat('a', 80)])->assertCreated();
    }

    public function test_the_server_never_fetches_the_url(): void
    {
        Http::fake();
        $this->actingAs($this->youth());
        $this->add()->assertCreated();
        Http::assertNothingSent();
    }

    public function test_the_database_enforces_kind_and_https(): void
    {
        $user = $this->youth();
        $insert = fn (array $o) => DB::transaction(fn () => DB::table('talent_links')->insert(array_merge([
            'id' => (string) Str::uuid(), 'user_id' => $user->id, 'kind' => 'website', 'label' => 'Site', 'url' => 'https://example.org',
        ], $o)));

        $insert([]);
        foreach (['unknown kind' => ['kind' => 'tiktok'], 'http' => ['url' => 'http://example.org'], 'javascript' => ['url' => 'javascript:alert(1)'], 'short label' => ['label' => 'a']] as $case => $override) {
            try {
                $insert($override);
                $this->fail("Database accepted: {$case}");
            } catch (QueryException) {
            }
        }
        $this->assertSame(1, TalentLink::count());
    }

    public function test_at_most_ten_links_and_reorder_needs_the_exact_set(): void
    {
        $user = $this->youth();
        $this->actingAs($user);
        $ids = [];
        for ($i = 0; $i < 10; $i++) {
            $ids[] = $this->add(['label' => "Link {$i}"])->assertCreated()->json('data.id');
        }
        $this->add()->assertUnprocessable()->assertJsonValidationErrors('limit');

        $reversed = array_reverse($ids);
        $this->putJson('/api/v1/me/talent/links/order', ['ids' => $reversed])->assertOk()->assertJsonPath('data.0.label', 'Link 9');
        $this->putJson('/api/v1/me/talent/links/order', ['ids' => array_slice($ids, 1)])->assertUnprocessable();
    }

    public function test_audit_entries_never_contain_urls_or_labels(): void
    {
        $this->actingAs($this->youth());
        $id = $this->add()->json('data.id');
        $this->patchJson("/api/v1/me/talent/links/{$id}", ['url' => 'https://example.org/private-path']);
        $this->deleteJson("/api/v1/me/talent/links/{$id}");

        $logs = AuditLog::where('action', 'like', 'talent.link_%')->orderBy('created_at')->get();
        $this->assertSame(['talent.link_added', 'talent.link_updated', 'talent.link_deleted'], $logs->pluck('action')->all());
        $this->assertSame(['url'], $logs[1]->metadata['fields']);
        $json = json_encode($logs->toArray());
        foreach (['github.com', 'private-path', 'My code'] as $value) {
            $this->assertStringNotContainsString($value, $json);
        }
    }

    public function test_links_are_not_a_profile_completion_item(): void
    {
        $this->actingAs($this->youth());
        $this->add()->assertCreated();
        $this->getJson('/api/v1/me/talent/completeness')->assertOk()->assertJsonCount(8, 'items');
    }
}
