<?php

namespace Tests\Feature\Registry;

use App\Models\User;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Documents\Models\Document;
use Tests\Feature\Documents\DocumentsTestCase;

/**
 * M2 Stage 8.3 (D-044, D-091, D-098): who can see registry records. Registry events are hidden from
 * general audit viewers; the access log needs registry.audit.view and every protected view is
 * recorded; young people see accesses to their own data by role, never the staff account.
 */
class RegistryVisibilityTest extends DocumentsTestCase
{
    private const REASON = ['reason_category' => 'support_request', 'reason' => 'The young person asked us to check their profile.'];

    /** @return array{0: User, 1: User, 2: Document} officer, subject, document */
    private function accessed(): array
    {
        $subject = $this->youth();
        $this->saveProfile($subject)->assertSuccessful();
        $document = $this->document($subject, ['scan_status' => Document::CLEAN, 'scanned_at' => now(), 'original_name' => 'NRC copy.pdf']);
        $officer = User::factory()->withRoles('verification_officer')->create();
        $this->actingAs($officer)->postJson("/api/v1/admin/registry/{$subject->id}/profile-access", self::REASON)->assertOk();
        $this->actingAs($officer)->postJson("/api/v1/admin/registry/{$subject->id}/documents/{$document->id}/access", self::REASON)->assertOk();
        $this->actingAs($officer)->postJson('/api/v1/admin/registry/search', ['query' => 'someone'] + self::REASON)->assertOk();

        return [$officer, $subject, $document];
    }

    public function test_registry_events_are_hidden_from_general_audit_viewers(): void
    {
        $this->accessed();
        foreach (['iaz_staff', 'iaz_admin'] as $role) {
            $staff = User::factory()->withRoles($role)->create();
            $entries = $this->actingAs($staff)->getJson('/api/v1/admin/audit-logs')->assertOk()->json('data');
            $this->assertEmpty(array_filter($entries, fn ($e) => str_starts_with($e['action'], 'registry.')), $role);
            $this->getJson('/api/v1/admin/audit-logs?action=registry.')->assertOk()->assertJsonCount(0, 'data');
            $this->getJson('/api/v1/admin/registry/access-log')->assertForbidden();
        }
        $this->assertSame(0, AuditLog::where('action', 'audit.protected_viewed')->count(), 'Ordinary audit views are not protected views');

        $super = User::factory()->withRoles('super_admin')->create();
        $seen = $this->actingAs($super)->getJson('/api/v1/admin/audit-logs?action=registry.&outcome=granted')->assertOk()->json('data');
        $this->assertEqualsCanonicalizing(['registry.profile_accessed', 'registry.document_accessed', 'registry.searched'], array_column($seen, 'action'));
        $viewed = AuditLog::where('action', 'audit.protected_viewed')->sole();
        $this->assertSame($super->id, $viewed->actor_id);
        $this->assertEquals(['view' => 'audit_log', 'includes' => ['registry'], 'filters' => ['action' => 'registry.', 'outcome' => 'granted']], $viewed->metadata);
    }

    public function test_the_access_log_shows_the_staff_account_and_each_view_is_recorded(): void
    {
        [$officer, $subject] = $this->accessed();
        $super = User::factory()->withRoles('super_admin')->create();

        $log = $this->actingAs($super)->getJson("/api/v1/admin/registry/access-log?subject_user_id={$subject->id}")->assertOk()->json();
        $this->assertSame(2, $log['meta']['total']);
        $this->assertSame([$officer->email, $officer->email], array_column(array_column($log['data'], 'actor'), 'email'));
        $this->assertSame(['document', 'profile'], array_column($log['data'], 'resource_type'));
        $this->assertSame(self::REASON['reason'], $log['data'][0]['reason']);
        $this->assertSame(3, $this->getJson('/api/v1/admin/registry/access-log?resource_type=search')->json('meta.total') + 2);
        $this->getJson('/api/v1/admin/registry/access-log?outcome=maybe')->assertJsonValidationErrors('outcome');

        $views = AuditLog::where('action', 'audit.protected_viewed')->where('metadata->view', 'registry_access_log')->orderBy('created_at')->get();
        $this->assertCount(2, $views);
        $this->assertSame(['subject_user_id' => $subject->id], $views[0]->metadata['filters']);

        // Registry staff cannot read the log of their own accesses.
        $this->actingAs($officer)->getJson('/api/v1/admin/registry/access-log')->assertForbidden();
    }

    public function test_young_people_see_their_own_accesses_by_role_never_the_staff_account(): void
    {
        [$officer, $subject, $document] = $this->accessed();

        $history = $this->actingAs($subject)->getJson('/api/v1/me/registry-access')->assertOk()->json();
        $this->assertSame(2, $history['meta']['total'], 'Profile and document accesses; searches are not listed');
        $this->assertSame(['NRC copy.pdf', 'Your profile'], array_column($history['data'], 'resource'));
        $this->assertSame(['Verification Officer', 'Verification Officer'], array_column($history['data'], 'role'));
        $this->assertSame('Support request from the young person', $history['data'][0]['reason_category']);
        $this->assertSame(self::REASON['reason'], $history['data'][0]['reason']);
        $json = json_encode($history);
        foreach ([$officer->id, $officer->email, $officer->first_name] as $never) {
            $this->assertStringNotContainsString($never, $json);
        }

        $document->forceFill(['deleted_at' => now(), 'storage_key' => null])->save();
        $this->assertSame('A document you have since deleted', $this->actingAs($subject)->getJson('/api/v1/me/registry-access')->json('data.0.resource'));

        $other = $this->youth();
        $this->actingAs($other)->getJson('/api/v1/me/registry-access')->assertOk()->assertJsonPath('meta.total', 0);
        $this->actingAs($officer)->getJson('/api/v1/me/registry-access')->assertForbidden();
    }
}
