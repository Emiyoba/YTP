<?php

namespace Tests\Feature\Talent;

use App\Modules\Audit\AuditLogger;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Talent\Models\ConsentRecord;
use App\Modules\Talent\Models\TalentProfile;
use DomainException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class PrivacyConsentTest extends TalentTestCase
{
    public function test_privacy_state_distinguishes_recorded_consent_from_actual_employer_visibility(): void
    {
        $user = $this->youth();
        $this->saveProfile($user)->assertCreated();

        $this->getJson('/api/v1/me/privacy')->assertOk()
            ->assertJsonPath('visibility', 'private')
            ->assertJsonPath('consent.granted', false)
            ->assertJsonPath('employer_discovery_active', true)
            ->assertJsonPath('findable', false)
            ->assertJsonPath('policy.version', '2');

        $this->grantConsent()->assertOk()
            ->assertJsonPath('visibility', 'discoverable')
            ->assertJsonPath('consent.granted', true)
            ->assertJsonPath('consent.current_policy_accepted', true)
            ->assertJsonPath('employer_discovery_active', true)
            ->assertJsonPath('findable', true); // M3.7: members of verified organisations can find it
    }

    public function test_discoverable_requires_explicit_agreement_to_the_current_policy(): void
    {
        $this->saveProfile($this->youth())->assertCreated();

        $this->putJson('/api/v1/me/privacy', ['visibility' => 'discoverable'])
            ->assertJsonValidationErrors('consent.agreed');
        $this->putJson('/api/v1/me/privacy', ['visibility' => 'discoverable', 'consent' => ['policy_version' => '2', 'agreed' => false]])
            ->assertJsonValidationErrors('consent.agreed');
        $this->putJson('/api/v1/me/privacy', ['visibility' => 'discoverable', 'consent' => ['policy_version' => '0', 'agreed' => true]])
            ->assertJsonValidationErrors('consent.policy_version');
        $this->putJson('/api/v1/me/privacy', ['visibility' => 'public'])->assertJsonValidationErrors('visibility');

        $this->assertSame('private', TalentProfile::sole()->visibility);
        $this->assertSame(0, ConsentRecord::count());
    }

    public function test_visibility_needs_a_saved_profile(): void
    {
        $this->actingAs($this->youth());
        $this->grantConsent()->assertJsonValidationErrors('visibility');
        $this->assertSame(0, ConsentRecord::count());
    }

    public function test_granting_records_one_consent_with_the_policy_hash_and_no_ip_or_user_agent(): void
    {
        $user = $this->youth();
        $this->saveProfile($user)->assertCreated();
        $this->grantConsent()->assertOk();
        $this->grantConsent()->assertOk(); // already granted: no duplicate

        $record = ConsentRecord::sole();
        $this->assertSame([$user->id, 'employer_discovery', 'granted', '2', 'web'], [
            $record->user_id, $record->purpose, $record->action, $record->policy_version, $record->channel,
        ]);
        $this->assertSame(hash('sha256', config('privacy.policies.employer_discovery.text')), $record->policy_text_sha256);
        $this->assertFalse(Schema::hasColumn('consent_records', 'ip_address'));
        $this->assertFalse(Schema::hasColumn('consent_records', 'user_agent'));
    }

    public function test_withdrawing_makes_the_profile_private_and_is_recorded(): void
    {
        $this->saveProfile($this->youth())->assertCreated();
        $this->grantConsent()->assertOk();

        $this->putJson('/api/v1/me/privacy', ['visibility' => 'private'])->assertOk()
            ->assertJsonPath('visibility', 'private')
            ->assertJsonPath('consent.granted', false);

        $this->assertSame(['withdrawn', 'granted'], $this->getJson('/api/v1/me/consents')->json('data.*.action'));
        $this->assertSame(1, AuditLog::where('action', 'privacy.consent_withdrawn')->count());
    }

    public function test_withdrawal_is_atomic_if_anything_fails_nothing_changes(): void
    {
        // Installed before the first request (route controllers are cached in
        // the test app). Only the LAST step of a withdrawal fails: the
        // "withdrawn" consent row has already been written at that point.
        $real = new AuditLogger;
        $this->mock(AuditLogger::class, function ($mock) use ($real) {
            $mock->shouldReceive('record')->andReturnUsing(function (string $action, ...$args) use ($real) {
                if ($action === 'privacy.visibility_changed' && ($args[3]['visibility'] ?? null) === 'private') {
                    throw new DomainException('audit store down');
                }

                return $real->record($action, ...$args);
            });
        });

        $this->saveProfile($this->youth())->assertCreated();
        $this->grantConsent()->assertOk();
        $this->withoutExceptionHandling();

        $thrown = false;
        try {
            $this->putJson('/api/v1/me/privacy', ['visibility' => 'private']);
        } catch (DomainException) {
            $thrown = true;
        }

        $this->assertTrue($thrown, 'The injected failure must reach the request');
        $this->assertSame('discoverable', TalentProfile::sole()->visibility);
        $this->assertSame(1, ConsentRecord::count(), 'The withdrawal record was rolled back with the failed change');
    }

    public function test_consent_records_cannot_be_changed_or_removed(): void
    {
        $this->saveProfile($this->youth())->assertCreated();
        $this->grantConsent()->assertOk();

        foreach (["update consent_records set action = 'withdrawn'", 'delete from consent_records', 'truncate consent_records'] as $sql) {
            try {
                DB::transaction(fn () => DB::statement($sql));
                $this->fail("Allowed: {$sql}");
            } catch (QueryException $e) {
                $this->assertStringContainsString('append-only', $e->getMessage());
            }
        }
        $this->assertSame(1, ConsentRecord::count());
    }

    public function test_consent_history_belongs_only_to_its_owner(): void
    {
        $owner = $this->youth();
        $this->saveProfile($owner)->assertCreated();
        $this->grantConsent()->assertOk();

        $this->actingAsFresh($this->youth())->getJson('/api/v1/me/consents')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_general_iaz_staff_and_admins_cannot_see_consent_or_visibility_events(): void
    {
        $owner = $this->youth();
        $this->saveProfile($owner)->assertCreated();
        $this->grantConsent()->assertOk();
        $this->assertTrue(AuditLog::where('action', 'privacy.consent_granted')->exists());

        foreach (['iaz_staff', 'iaz_admin', 'super_admin'] as $role) {
            $entries = $this->actingAsFresh($this->user($role))->getJson('/api/v1/admin/audit-logs')->assertOk()->json('data');
            $this->assertEmpty(array_filter($entries, fn ($e) => str_starts_with($e['action'], 'privacy.')), $role);
            $this->getJson('/api/v1/admin/audit-logs?action=privacy.')->assertOk()->assertJsonCount(0, 'data');
        }

        // No role holds the reserved permission by default.
        $this->assertSame(0, DB::table('permission_role')->join('permissions', 'permissions.id', '=', 'permission_role.permission_id')
            ->where('permissions.slug', 'privacy.records.view')->count());
    }

    public function test_privacy_changes_are_rate_limited(): void
    {
        $this->saveProfile($this->youth())->assertCreated();
        for ($i = 0; $i < 10; $i++) {
            $this->putJson('/api/v1/me/privacy', ['visibility' => 'private'])->assertOk();
        }
        $this->putJson('/api/v1/me/privacy', ['visibility' => 'private'])->assertTooManyRequests();
    }
}
