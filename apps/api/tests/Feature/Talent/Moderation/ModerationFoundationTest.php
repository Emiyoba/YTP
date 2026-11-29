<?php

namespace Tests\Feature\Talent\Moderation;

use App\Modules\Talent\Moderation\Services\ExceptionHasher;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/** Checkpoint 4.3 P1: tables, database rules, permissions and HMAC keys (M2_PLAN §1c, D-077). */
class ModerationFoundationTest extends ModerationTestCase
{
    public function test_the_permissions_are_exactly_as_approved(): void
    {
        $perms = fn (string $slug) => DB::table('permissions')->join('permission_role', 'permissions.id', '=', 'permission_role.permission_id')
            ->join('roles', 'roles.id', '=', 'permission_role.role_id')->where('roles.slug', $slug)->pluck('permissions.slug')->all();

        foreach (['iaz_admin', 'super_admin'] as $role) {
            $this->assertContains('content.moderate', $perms($role));
        }
        $this->assertContains('moderation.redaction.approve', $perms('super_admin'));
        $this->assertNotContains('moderation.redaction.approve', $perms('iaz_admin'));
        foreach (['iaz_catalogue_editor', 'iaz_staff', 'youth', 'client', 'employer', 'mentor', 'training_partner'] as $role) {
            $this->assertNotContains('content.moderate', $perms($role), $role);
            $this->assertNotContains('moderation.redaction.approve', $perms($role), $role);
        }
    }

    public function test_restrictions_hold_no_user_identifiers(): void
    {
        $columns = array_column(DB::select("select column_name from information_schema.columns where table_name = 'content_restrictions'"), 'column_name');
        $this->assertNotContains('user_id', $columns);
        $this->assertNotContains('entry_id', $columns);
        $this->assertSame(['restricted_by', 'lifted_by'], array_values(array_intersect($columns, ['restricted_by', 'lifted_by'])));
    }

    public function test_the_database_enforces_the_moderation_rules(): void
    {
        $owner = $this->youth();
        $entry = $this->customSkill($owner, 'Some wording');
        $restriction = $this->restriction('Some wording');
        $appeal = $this->appeal($entry, $restriction);
        $admin = $this->user('super_admin');

        $invalid = [
            'unknown reason' => fn () => DB::table('content_restrictions')->insert(['id' => Str::uuid(), 'kind' => 'skill', 'term_key' => 'x', 'reason' => 'rude', 'status' => 'active', 'restricted_at' => now()]),
            'second active restriction' => fn () => DB::table('content_restrictions')->insert(['id' => Str::uuid(), 'kind' => 'skill', 'term_key' => 'some wording', 'reason' => 'other', 'status' => 'active', 'restricted_at' => now()]),
            'lifted without time' => fn () => DB::table('content_restrictions')->insert(['id' => Str::uuid(), 'kind' => 'skill', 'term_key' => 'y', 'reason' => 'other', 'status' => 'lifted', 'restricted_at' => now()]),
            'second pending appeal' => fn () => DB::table('moderation_appeals')->insert(['id' => Str::uuid(), 'case_reference' => 'MOD-DUP001', 'entry_type' => 'skill', 'entry_id' => $entry->id, 'restriction_id' => $restriction->id, 'wording' => 'w', 'term_key' => 'w', 'status' => 'pending']),
            'snapshot missing without redaction' => fn () => DB::table('moderation_appeals')->where('id', $appeal->id)->update(['wording' => null]),
            'malformed hmac' => fn () => DB::table('moderation_exceptions')->insert(['id' => Str::uuid(), 'appeal_id' => $appeal->id, 'restriction_id' => $restriction->id, 'entry_type' => 'skill', 'entry_id' => $entry->id, 'wording_hmac' => 'not-hex', 'hmac_key_version' => 'v1', 'rationale' => 'r', 'granted_at' => now(), 'status' => 'active']),
            'self-approved redaction' => fn () => DB::table('moderation_redaction_requests')->insert(['id' => Str::uuid(), 'appeal_id' => $appeal->id, 'requested_by' => $admin->id, 'redaction_reason' => 'legal_requirement', 'request_rationale' => 'r', 'requested_at' => now(), 'status' => 'approved', 'decided_by' => $admin->id, 'decided_at' => now()]),
            'identity reason too short' => fn () => DB::table('moderation_identity_access')->insert(['id' => Str::uuid(), 'appeal_id' => $appeal->id, 'reason' => 'short', 'created_at' => now(), 'notice_status' => 'sent']),
            'delay without justification' => fn () => DB::table('moderation_identity_access')->insert(['id' => Str::uuid(), 'appeal_id' => $appeal->id, 'reason' => 'A documented reason.', 'created_at' => now(), 'notice_status' => 'delayed']),
        ];
        // Since P5 (D-081) the redaction guards refuse these two before the CHECKs
        // are reached (SQLSTATE 42501); both remain refused.
        $guardedByP5 = ['snapshot missing without redaction', 'self-approved redaction'];
        foreach ($invalid as $label => $write) {
            try {
                DB::transaction($write);
                $this->fail("The database accepted: {$label}");
            } catch (QueryException $e) {
                $allowed = in_array($label, $guardedByP5, true) ? ['23514', '23505', '42501'] : ['23514', '23505'];
                $this->assertContains($e->getCode(), $allowed, $label.': '.$e->getMessage());
            }
        }
    }

    public function test_the_hasher_uses_the_exact_wording_and_fails_closed(): void
    {
        $hasher = app(ExceptionHasher::class);
        $this->assertSame(['v1', 'v2'], $hasher->availableVersions());
        $this->assertSame('v1', $hasher->currentVersion());

        $hmac = $hasher->hash('Kapenta net mending', 'v1');
        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $hmac);
        $this->assertTrue($hasher->verify('Kapenta net mending', $hmac, 'v1'));
        $this->assertFalse($hasher->verify('kapenta net mending', $hmac, 'v1'), 'exact wording, case-sensitive');
        $this->assertFalse($hasher->verify('Kapenta net mending', $hmac, 'v2'), 'different key');
        $this->assertFalse($hasher->verify('Kapenta net mending', $hmac, 'v9'), 'unknown version fails closed');
        $this->assertFalse($hasher->verify(null, $hmac, 'v1'));
        $this->assertNotSame(hash('sha256', 'Kapenta net mending'), $hmac, 'keyed, not a plain hash');
        $this->assertNotSame(hash_hmac('sha256', 'Kapenta net mending', (string) config('app.key')), $hmac, 'never APP_KEY');

        config(['moderation.hmac_keys' => 'v1:short', 'moderation.hmac_current' => 'v1']);
        $this->expectException(RuntimeException::class);
        app(ExceptionHasher::class)->currentVersion();
    }
}
