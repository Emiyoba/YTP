<?php

namespace Tests\Feature\Registry;

use App\Models\User;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Documents\Models\Document;
use App\Modules\Talent\Models\TalentSkill;
use App\Modules\Talent\Moderation\Models\ContentRestriction;
use App\Modules\Talent\Support\TermKey;
use Tests\Feature\Documents\DocumentsTestCase;

/**
 * M2 Stage 8.4 (D-098): a young person's own data export. Only their data (proved against a second
 * user's data), no file contents, storage keys or staff identities; rate-limited and audited.
 */
class DataExportTest extends DocumentsTestCase
{
    /** Gives a young person one of each kind of record, all marked with $tag. */
    private function populate(User $user, string $tag): Document
    {
        $this->actingAs($user);
        $this->saveProfile($user, ['headline' => "{$tag} headline"])->assertSuccessful();
        $this->grantConsent()->assertOk();
        $this->postJson('/api/v1/me/talent/links', ['kind' => 'portfolio', 'label' => "{$tag} portfolio", 'url' => "https://example.org/{$tag}"])->assertCreated();
        $this->postJson('/api/v1/me/talent/referees', ['full_name' => "{$tag} Referee", 'email' => "{$tag}@example.org", 'permission' => true])->assertCreated();
        $skill = new TalentSkill;
        $skill->forceFill(['user_id' => $user->id, 'custom_name' => "{$tag} wording", 'proficiency' => 'advanced', 'is_top' => false])->save();
        $cv = $this->postJson('/api/v1/me/cvs', ['title' => "{$tag} CV", 'template' => 'classic'])->assertCreated()->json('data.id');
        $this->postJson("/api/v1/me/cvs/{$cv}/versions")->assertCreated();

        return $this->document($user, ['scan_status' => Document::CLEAN, 'scanned_at' => now(), 'original_name' => "{$tag} certificate.pdf"]);
    }

    public function test_the_export_contains_only_the_users_own_data_and_no_secrets(): void
    {
        $owner = $this->youth();
        $document = $this->populate($owner, 'Alpha');
        $other = $this->youth();
        $this->populate($other, 'Bravo');
        ContentRestriction::create(['kind' => 'skill', 'term_key' => TermKey::of('Alpha wording'), 'reason' => 'abusive', 'status' => 'active', 'restricted_at' => now()]);

        $officer = User::factory()->withRoles('registry_officer')->create();
        $this->actingAs($officer)->postJson("/api/v1/admin/registry/{$owner->id}/profile-access", ['reason_category' => 'support_request', 'reason' => 'They asked for help with their profile.'])->assertOk();

        $response = $this->actingAs($owner)->get('/api/v1/me/data-export')->assertOk();
        $this->assertStringContainsString('attachment;', (string) $response->headers->get('Content-Disposition'));
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $export = $response->json();
        $json = (string) $response->getContent();

        $this->assertSame('ytp-data-export/1', $export['format']);
        $this->assertSame($owner->email, $export['account']['email']);
        $this->assertSame('Alpha headline', $export['profile']['headline']);
        $this->assertSame(['Alpha portfolio'], array_column($export['links'], 'label'));
        $this->assertSame(['Alpha Referee'], array_column($export['referees'], 'full_name'));
        $this->assertSame(['Alpha certificate.pdf'], array_column($export['documents'], 'name'));
        $this->assertSame('Alpha CV', $export['cvs'][0]['title']);
        $this->assertSame(1, $export['cvs'][0]['versions'][0]['version_number']);
        $this->assertSame('granted', $export['consent_history'][0]['action']);
        $this->assertTrue($export['skills'][0]['moderation']['hidden_from_others'], 'Their own entry, with its status');
        $this->assertSame([['role' => 'Registry Officer', 'resource_type' => 'profile', 'reason_category' => 'Support request from the young person',
            'reason' => 'They asked for help with their profile.']], array_map(fn ($a) => array_diff_key($a, ['at' => 1]), $export['registry_access']));

        foreach (['Bravo', $other->email, $other->id, $officer->email, $officer->id, (string) $document->storage_key, 'storage_key', 'sha256', 'abusive', 'custom_key'] as $never) {
            $this->assertStringNotContainsString($never, $json);
        }

        $exported = AuditLog::where('action', 'talent.data_exported')->sole();
        $this->assertSame([$owner->id, $owner->id], [$exported->actor_id, $exported->subject_id]);
        $this->assertSame(['format' => 'ytp-data-export/1'], $exported->metadata);
    }

    public function test_the_export_is_owner_only_and_rate_limited(): void
    {
        $this->getJson('/api/v1/me/data-export')->assertUnauthorized();
        $this->actingAs(User::factory()->withRoles('registry_officer')->create())->getJson('/api/v1/me/data-export')->assertForbidden();

        $owner = $this->youth();
        for ($i = 0; $i < 5; $i++) {
            $this->actingAs($owner)->getJson('/api/v1/me/data-export')->assertOk()->assertJsonPath('profile', null);
        }
        $this->actingAs($owner)->getJson('/api/v1/me/data-export')->assertTooManyRequests();
        $this->assertSame(5, AuditLog::where('action', 'talent.data_exported')->count());
    }
}
