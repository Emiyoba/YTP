<?php

namespace Tests\Feature\Registry;

use App\Models\User;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Documents\Models\Document;
use App\Modules\Registry\Models\RegistryAccess;
use App\Modules\Talent\Models\TalentReferee;
use App\Modules\Talent\Models\TalentSkill;
use App\Modules\Talent\Moderation\Models\ContentRestriction;
use App\Modules\Talent\Support\TermKey;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Documents\DocumentsTestCase;

/**
 * M2 Stage 8.2 (D-034, D-042, D-091, D-098): registry search, profile access and document access.
 * Each needs the permission and a reason; each granted access writes exactly one access-log row
 * and one audit entry; refusals are recorded as denied; the log is append-only.
 */
class RegistryAccessTest extends DocumentsTestCase
{
    private const SPA = ['Referer' => 'http://localhost:3000/', 'Accept' => 'application/json'];

    private const REASON = ['reason_category' => 'verification', 'reason' => 'Checking the Grade 12 certificate for the bursary.'];

    private function staff(string ...$roles): User
    {
        return User::factory()->withRoles(...$roles)->create();
    }

    private function subject(string $name = 'Chanda Mwila'): User
    {
        $user = $this->youth();
        [$first, $last] = explode(' ', $name, 2);
        $user->forceFill(['first_name' => $first, 'last_name' => $last])->save();
        $this->saveProfile($user)->assertSuccessful();

        return $user;
    }

    public function test_every_registry_action_needs_a_reason_and_a_missing_reason_writes_nothing(): void
    {
        $officer = $this->staff('verification_officer');
        $subject = $this->subject();
        $document = $this->document($subject, ['scan_status' => Document::CLEAN, 'scanned_at' => now()]);

        $requests = [
            ['/api/v1/admin/registry/search', ['query' => 'Chanda']],
            ["/api/v1/admin/registry/{$subject->id}/profile-access", []],
            ["/api/v1/admin/registry/{$subject->id}/documents/{$document->id}/access", []],
        ];
        foreach ($requests as [$url, $body]) {
            $this->actingAs($officer)->postJson($url, $body)->assertUnprocessable()->assertJsonValidationErrors(['reason_category', 'reason']);
            $this->actingAs($officer)->postJson($url, $body + ['reason_category' => 'curiosity', 'reason' => 'short'])
                ->assertUnprocessable()->assertJsonValidationErrors(['reason_category', 'reason']);
        }
        $this->assertSame(0, RegistryAccess::count());
        $this->assertSame(0, AuditLog::where('action', 'like', 'registry.%')->count());
    }

    public function test_search_returns_minimal_results_for_young_people_only_and_is_logged_once(): void
    {
        $officer = $this->staff('registry_officer');
        $subject = $this->subject('Chanda Mwila');
        $this->subject('Bwalya Chanda');
        User::factory()->withRoles('employer')->create(['first_name' => 'Chanda', 'last_name' => 'Employer']);

        $results = $this->actingAs($officer)->postJson('/api/v1/admin/registry/search', ['query' => 'chanda'] + self::REASON)
            ->assertOk()->assertJsonPath('limit', 20)->json('data');
        $this->assertSame(['Bwalya Chanda', 'Chanda Mwila'], array_column($results, 'name'));
        $this->assertSame(['id', 'name', 'province', 'joined'], array_keys($results[0]), 'Minimal results only');

        $byEmail = $this->actingAs($officer)->postJson('/api/v1/admin/registry/search', ['query' => strtoupper($subject->email)] + self::REASON)->json('data');
        $this->assertSame([$subject->id], array_column($byEmail, 'id'));
        $this->actingAs($officer)->postJson('/api/v1/admin/registry/search', ['query' => '%'] + self::REASON)->assertUnprocessable();
        $this->assertSame([], $this->actingAs($officer)->postJson('/api/v1/admin/registry/search', ['query' => '%_'] + self::REASON)->json('data'), 'Wildcards are literal');

        $first = RegistryAccess::orderBy('created_at')->first();
        $this->assertSame(3, RegistryAccess::count());
        $this->assertSame(['registry_officer', null, 'search', 'granted', 'verification'], [$first->actor_role, $first->subject_user_id, $first->resource_type, $first->outcome, $first->reason_category]);
        $this->assertSame(self::REASON['reason'], $first->reason);
        $audit = AuditLog::where('action', 'registry.searched')->where('metadata->access_id', $first->id)->sole();
        $this->assertSame($officer->id, $audit->actor_id);
        $this->assertSame(2, $audit->metadata['results']);
        $this->assertStringNotContainsString('bursary', json_encode(AuditLog::all()->toArray()), 'The reason text stays in the access log');
        $this->assertStringNotContainsString('Chanda', json_encode(AuditLog::all()->toArray()), 'Search terms and results are not copied');
    }

    public function test_the_profile_shows_only_third_party_content_and_never_referees_email_or_cvs(): void
    {
        $officer = $this->staff('registry_officer');
        $subject = $this->subject();
        $skill = new TalentSkill;
        $skill->forceFill(['user_id' => $subject->id, 'custom_name' => 'Hidden wording', 'proficiency' => 'advanced', 'is_top' => false])->save();
        $referee = new TalentReferee(['full_name' => 'Mrs Mutale Banda', 'email' => 'm.banda@example.org', 'permission_confirmed_at' => now()]);
        $referee->user_id = $subject->id;
        $referee->save();
        $this->document($subject, ['scan_status' => Document::CLEAN, 'scanned_at' => now()]);

        $url = "/api/v1/admin/registry/{$subject->id}/profile-access";
        $data = $this->actingAs($officer)->postJson($url, self::REASON)->assertOk()->json('data');
        $this->assertSame('Chanda Mwila', $data['name']);
        $this->assertSame(['Hidden wording'], array_column($data['sections']['skills'], 'name'));
        $this->assertArrayNotHasKey('documents', $data, 'Documents are listed only with the document permission');
        $json = json_encode($data);
        foreach ([$subject->email, 'Banda', 'referees', 'cvs', 'consent'] as $never) {
            $this->assertStringNotContainsString($never, $json);
        }

        ContentRestriction::create(['kind' => 'skill', 'term_key' => TermKey::of('Hidden wording'), 'reason' => 'abusive', 'status' => 'active', 'restricted_at' => now()]);
        $this->assertSame([], $this->actingAs($officer)->postJson($url, self::REASON)->json('data.sections.skills'), 'Moderated wording is hidden from registry staff');

        $this->assertSame(2, RegistryAccess::where('subject_user_id', $subject->id)->where('resource_type', 'profile')->where('outcome', 'granted')->count());
        $this->assertSame(2, AuditLog::where('action', 'registry.profile_accessed')->where('subject_id', $subject->id)->count());

        $this->actingAs($officer)->postJson('/api/v1/admin/registry/'.$officer->id.'/profile-access', self::REASON)->assertNotFound(); // staff are not in the registry
    }

    public function test_documents_need_the_document_permission_and_a_session_bound_five_minute_link(): void
    {
        $subject = $this->subject();
        $content = $this->pdfBytes('Grade 12 certificate');
        $document = $this->document($subject, ['scan_status' => Document::CLEAN, 'scanned_at' => now(), 'original_name' => 'Grade 12.pdf'], $content);
        $url = "/api/v1/admin/registry/{$subject->id}/documents/{$document->id}/access";

        $officer = $this->staff('registry_officer');
        $this->actingAs($officer)->postJson($url, self::REASON)->assertForbidden();
        $denied = RegistryAccess::sole();
        $this->assertSame(['document', 'denied', $document->id, $subject->id, null], [$denied->resource_type, $denied->outcome, $denied->resource_id, $denied->subject_user_id, $denied->actor_role]);
        $this->assertSame('permission', AuditLog::where('action', 'registry.access_denied')->sole()->metadata['denied_because']);

        $verifier = $this->staff('verification_officer');
        $listed = $this->actingAs($verifier)->postJson("/api/v1/admin/registry/{$subject->id}/profile-access", self::REASON)->json('data.documents');
        $this->assertSame([$document->id], array_column($listed, 'id'));

        $link = $this->actingAs($verifier)->postJson($url, self::REASON)->assertOk()->json('data');
        $this->assertEqualsWithDelta(now()->addMinutes(5)->getTimestamp(), strtotime($link['expires_at']), 5);
        $response = $this->actingAs($verifier)->get($link['url'], self::SPA)->assertOk();
        $this->assertSame($content, $response->streamedContent());
        $this->assertSame("sandbox; default-src 'none'", $response->headers->get('Content-Security-Policy'));
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));

        // Bound to the same staff member, the permission and the link.
        $other = $this->staff('verification_officer');
        $this->actingAs($other)->get($link['url'], self::SPA)->assertNotFound();
        $this->actingAs($subject)->get($link['url'], self::SPA)->assertForbidden();
        $this->actingAs($verifier)->get($link['url'].'x', self::SPA)->assertForbidden();
        $this->travel(6)->minutes();
        $this->actingAs($verifier)->get($link['url'], self::SPA)->assertForbidden();

        $granted = RegistryAccess::where('outcome', 'granted')->where('resource_type', 'document')->sole();
        $this->assertSame('verification_officer', $granted->actor_role);
        $this->assertStringNotContainsString('signature', json_encode(AuditLog::all()->toArray()), 'Links are never logged');
    }

    public function test_unavailable_documents_and_cv_files_are_refused_and_recorded(): void
    {
        $verifier = $this->staff('verification_officer');
        $subject = $this->subject();
        $pending = $this->document($subject);
        $cv = $this->document($subject, ['scan_status' => Document::CLEAN, 'scanned_at' => now(), 'purpose' => 'cv', 'extension' => 'pdf']);
        $someoneElses = $this->document($this->youth(), ['scan_status' => Document::CLEAN, 'scanned_at' => now()]);

        foreach ([$pending, $cv, $someoneElses] as $document) {
            $this->actingAs($verifier)->postJson("/api/v1/admin/registry/{$subject->id}/documents/{$document->id}/access", self::REASON)->assertNotFound();
        }
        $this->assertSame(3, RegistryAccess::where('outcome', 'denied')->where('resource_type', 'document')->count());
        $this->assertSame(0, RegistryAccess::where('outcome', 'granted')->count());
    }

    public function test_staff_without_registry_roles_are_refused_and_recorded_and_others_never_reach_it(): void
    {
        $subject = $this->subject();
        foreach (['iaz_staff', 'iaz_admin', 'super_admin'] as $role) {
            $staff = $this->staff($role);
            $this->actingAs($staff)->postJson('/api/v1/admin/registry/search', ['query' => 'Chanda'] + self::REASON)->assertForbidden();
            $this->actingAs($staff)->postJson("/api/v1/admin/registry/{$subject->id}/profile-access", self::REASON)->assertForbidden();
        }
        $this->assertSame(6, RegistryAccess::where('outcome', 'denied')->count());
        $this->assertSame(0, RegistryAccess::where('outcome', 'granted')->count());

        $this->actingAs($this->youth())->postJson('/api/v1/admin/registry/search', ['query' => 'Chanda'] + self::REASON)->assertForbidden();
        $this->app['auth']->forgetGuards();
        $this->postJson('/api/v1/admin/registry/search', ['query' => 'Chanda'] + self::REASON)->assertUnauthorized();
    }

    public function test_the_access_log_is_append_only_and_requires_a_reason_for_granted_access(): void
    {
        $officer = $this->staff('registry_officer');
        $subject = $this->subject();
        $this->actingAs($officer)->postJson("/api/v1/admin/registry/{$subject->id}/profile-access", self::REASON)->assertOk();
        $id = RegistryAccess::sole()->id;

        foreach (["UPDATE registry_access_log SET reason = 'changed reason text' WHERE id = '{$id}'", "DELETE FROM registry_access_log WHERE id = '{$id}'", 'TRUNCATE registry_access_log'] as $sql) {
            try {
                DB::transaction(fn () => DB::statement($sql));
                $this->fail("Allowed: {$sql}");
            } catch (QueryException $e) {
                $this->assertStringContainsString('registry_access_log is append-only', $e->getMessage());
            }
        }
        try {
            DB::transaction(fn () => RegistryAccess::create(['actor_id' => $officer->id, 'actor_role' => 'registry_officer', 'subject_user_id' => $subject->id,
                'resource_type' => 'profile', 'reason_category' => 'other', 'reason' => 'too short', 'outcome' => 'granted']));
            $this->fail('A granted access without a valid reason was stored');
        } catch (QueryException $e) {
            $this->assertStringContainsString('registry_access_log_reason_check', $e->getMessage());
        }
    }

    public function test_registry_actions_are_rate_limited_per_staff_member(): void
    {
        $verifier = $this->staff('verification_officer');
        $subject = $this->subject();
        $document = $this->document($subject, ['scan_status' => Document::CLEAN, 'scanned_at' => now()]);
        for ($i = 0; $i < 10; $i++) {
            $this->actingAs($verifier)->postJson("/api/v1/admin/registry/{$subject->id}/documents/{$document->id}/access", self::REASON)->assertOk();
        }
        $this->actingAs($verifier)->postJson("/api/v1/admin/registry/{$subject->id}/documents/{$document->id}/access", self::REASON)->assertTooManyRequests();
        $this->assertSame(10, RegistryAccess::count());
    }
}
