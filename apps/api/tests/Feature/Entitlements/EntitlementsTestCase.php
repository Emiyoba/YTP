<?php

namespace Tests\Feature\Entitlements;

use App\Models\User;
use App\Modules\Entitlements\Models\EntitlementGrant;
use App\Modules\Opportunities\Models\Organisation;
use App\Modules\Opportunities\Models\OrganisationMember;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Identity\IdentityTestCase;

/** Shared set-up for M5a (D-139): two finance officers, an organisation with an owner and a recruiter. */
abstract class EntitlementsTestCase extends IdentityTestCase
{
    protected const FEATURE = 'employer.invitations';

    protected const REASON = 'Agreed with the partner for the programme.';

    protected User $officer;

    protected User $second;

    protected User $owner;

    protected User $recruiter;

    protected Organisation $org;

    protected function setUp(): void
    {
        parent::setUp();
        $this->officer = $this->user('finance_officer');
        $this->second = $this->user('finance_officer');
        $this->owner = $this->user('employer');
        $this->recruiter = $this->user('employer');
        $this->org = $this->organisation('Copperbelt Solar Ltd', $this->owner);
        OrganisationMember::create(['organisation_id' => $this->org->id, 'user_id' => $this->recruiter->id, 'role' => 'recruiter', 'joined_at' => now()]);
    }

    protected function organisation(string $name, ?User $owner = null): Organisation
    {
        $organisation = Organisation::create(['name' => $name, 'type' => 'company', 'contact_email' => 'a@example.org']);
        OrganisationMember::create(['organisation_id' => $organisation->id, 'user_id' => ($owner ?? $this->user('employer'))->id, 'role' => 'owner', 'joined_at' => now()]);

        return $organisation;
    }

    protected function date(int $days): string
    {
        return now('Africa/Lusaka')->addDays($days)->toDateString();
    }

    protected function requestGrant(array $data = [], ?User $as = null): TestResponse
    {
        return $this->actingAsFresh($as ?? $this->officer)->postJson('/api/v1/admin/entitlements/grants', $data + [
            'holder' => 'organisation', 'organisation_id' => $this->org->id, 'feature' => self::FEATURE, 'source' => 'complimentary',
            'value' => 50, 'starts_on' => $this->date(0), 'ends_on' => $this->date(60), 'reason' => self::REASON,
        ]);
    }

    protected function decideGrant(string $id, string $decision = 'approve', ?User $as = null): TestResponse
    {
        return $this->actingAsFresh($as ?? $this->second)->postJson("/api/v1/admin/entitlements/grants/{$id}/{$decision}", ['note' => 'Checked against the agreement.']);
    }

    /** An approved individual grant for the organisation. */
    protected function grant(int $value = 50, array $data = []): EntitlementGrant
    {
        $id = $this->requestGrant(['value' => $value] + $data)->assertCreated()->json('data.id');
        $this->decideGrant($id)->assertOk();

        return EntitlementGrant::findOrFail($id);
    }

    protected function requestAgreement(array $data = [], ?User $as = null): TestResponse
    {
        return $this->actingAsFresh($as ?? $this->officer)->postJson('/api/v1/admin/entitlements/agreements', $data + [
            'reference' => 'IAZ-2027-01', 'partner_name' => 'Interns Association of Zambia', 'starts_on' => $this->date(0), 'ends_on' => $this->date(180),
            'max_organisations' => 2, 'contact_name' => 'Programme lead', 'contact_email' => 'programme@example.org',
            'notes' => 'Sponsored invitations for the 2027 internship drive.', 'terms' => [['feature' => self::FEATURE, 'value' => 60]],
        ]);
    }

    protected function agreement(array $data = []): string
    {
        $id = $this->requestAgreement($data)->assertCreated()->json('data.id');
        $this->actingAsFresh($this->second)->postJson("/api/v1/admin/entitlements/agreements/{$id}/approve", ['note' => 'Signed copy checked.'])->assertOk();

        return $id;
    }

    protected function add(string $agreement, array $organisations, array $extra = [], ?User $as = null): TestResponse
    {
        return $this->actingAsFresh($as ?? $this->officer)->postJson("/api/v1/admin/entitlements/agreements/{$agreement}/organisations",
            $extra + ['organisation_ids' => $organisations, 'reason' => 'Member of the 2027 internship drive.']);
    }

    protected function ask(?User $as = null, array $data = []): TestResponse
    {
        return $this->actingAsFresh($as ?? $this->recruiter)->postJson("/api/v1/employer/organisations/{$this->org->id}/allowances/requests",
            $data + ['feature' => self::FEATURE, 'reason' => 'We are hiring 40 interns for the mining season.', 'value' => 40]);
    }

    /** The notices a person has, by kind. @return list<array<string, mixed>> */
    protected function notices(User $user, ?string $kind = null): array
    {
        return $user->notifications()->get()->pluck('data')->filter(fn ($d) => $kind === null || $d['kind'] === $kind)->values()->all();
    }

    /** Adds a feature to the catalogue for a test (the catalogue is set by migrations only, E6). */
    protected function define(string $code, string $subject, string $kind = 'limit', int $free = 5, ?string $period = 'day', int $max = 100): void
    {
        DB::statement('ALTER TABLE entitlement_definitions DISABLE TRIGGER entitlement_definitions_guard');
        DB::table('entitlement_definitions')->insert([
            'code' => $code, 'name' => ucfirst(str_replace('.', ' ', $code)), 'description' => 'A test feature.', 'kind' => $kind, 'subject' => $subject,
            'free_value' => $kind === 'boolean' ? 0 : $free, 'period' => $kind === 'boolean' ? null : $period, 'max_value' => $kind === 'boolean' ? 1 : $max,
            'unit' => 'uses', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::statement('ALTER TABLE entitlement_definitions ENABLE TRIGGER entitlement_definitions_guard');
    }
}
