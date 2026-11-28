<?php

namespace Tests\Feature\Talent;

use App\Modules\Audit\Models\AuditLog;
use App\Modules\Talent\Models\Country;
use App\Modules\Talent\Models\TalentCertification;
use App\Modules\Talent\Models\TalentEducation;
use App\Modules\Talent\Support\MonthDate;

/**
 * Conventional partial PATCH (Stage 3 review): omitted fields stay unchanged,
 * explicit null clears optional fields, and the merged record is validated
 * as a whole, so partial updates cannot bypass any rule.
 */
class PartialUpdateTest extends TalentTestCase
{
    private function createEducation(array $overrides = []): string
    {
        return $this->postJson('/api/v1/me/talent/education', array_merge([
            'level' => 'bachelors',
            'institution_name' => 'University of Zambia',
            'qualification' => 'BSc Statistics',
            'field_of_study' => 'Statistics',
            'country_id' => Country::where('iso_alpha2', 'ZM')->value('id'),
            'location' => 'Lusaka',
            'start_date' => '2019-01',
            'end_date' => '2023-01',
            'status' => 'completed',
            'grade' => 'Merit',
            'description' => 'Final project on maternal health data.',
        ], $overrides))->assertCreated()->json('data.id');
    }

    private function createCertification(array $overrides = []): string
    {
        return $this->postJson('/api/v1/me/talent/certifications', array_merge([
            'name' => 'First Aid',
            'issuer' => 'Red Cross',
            'issued_on' => '2020-01',
            'expires_on' => '2022-01',
            'credential_id' => 'FA-1',
            'credential_url' => 'https://example.org/verify/FA-1',
        ], $overrides))->assertCreated()->json('data.id');
    }

    public function test_patching_one_education_field_leaves_every_other_field_unchanged(): void
    {
        $this->actingAs($this->youth());
        $id = $this->createEducation();
        $before = TalentEducation::findOrFail($id)->only(['level', 'institution_name', 'qualification', 'field_of_study',
            'country_id', 'location', 'start_date', 'end_date', 'status', 'description', 'position', 'verification_status']);

        $this->patchJson("/api/v1/me/talent/education/{$id}", ['grade' => 'Distinction'])->assertOk()
            ->assertJsonPath('data.grade', 'Distinction')
            ->assertJsonPath('data.qualification', 'BSc Statistics')
            ->assertJsonPath('data.end_date', '2023-01');

        $after = TalentEducation::findOrFail($id);
        $this->assertSame('Distinction', $after->grade);
        $this->assertEquals($before, $after->only(array_keys($before)));

        // Only the changed field is audited.
        $this->assertSame(['grade'], AuditLog::where('action', 'talent.education_updated')->sole()->metadata['fields']);
    }

    public function test_explicit_null_clears_an_optional_field_and_omission_does_not(): void
    {
        $this->actingAs($this->youth());
        $id = $this->createEducation();

        $this->patchJson("/api/v1/me/talent/education/{$id}", ['grade' => null, 'country_id' => null])->assertOk()
            ->assertJsonPath('data.grade', null)
            ->assertJsonPath('data.country', null)
            ->assertJsonPath('data.location', 'Lusaka')
            ->assertJsonPath('data.field_of_study', 'Statistics');
    }

    public function test_an_empty_patch_changes_nothing_and_writes_no_audit_entry(): void
    {
        $this->actingAs($this->youth());
        $id = $this->createEducation();
        $before = TalentEducation::findOrFail($id)->toArray();

        $this->patchJson("/api/v1/me/talent/education/{$id}", [])->assertOk();

        $this->assertEquals($before, TalentEducation::findOrFail($id)->toArray());
        $this->assertSame(0, AuditLog::where('action', 'talent.education_updated')->count());
    }

    public function test_partial_updates_are_validated_against_the_merged_record(): void
    {
        $this->actingAs($this->youth());
        $studying = $this->createEducation(['status' => 'in_progress', 'end_date' => null, 'start_date' => '2024-02']);

        // Status alone: completed now needs an end date (stored end date is null).
        $this->patchJson("/api/v1/me/talent/education/{$studying}", ['status' => 'completed'])
            ->assertUnprocessable()->assertJsonValidationErrors('end_date');

        // End date alone: before the stored start date.
        $this->patchJson("/api/v1/me/talent/education/{$studying}", ['end_date' => '2024-01'])
            ->assertUnprocessable()->assertJsonValidationErrors('end_date');

        // Required field cannot be blanked.
        $this->patchJson("/api/v1/me/talent/education/{$studying}", ['qualification' => null])
            ->assertUnprocessable()->assertJsonValidationErrors('qualification');

        // Future end with a non-studying status is refused even when sent together.
        $future = MonthDate::thisMonth()->addMonths(2)->format('Y-m');
        $this->patchJson("/api/v1/me/talent/education/{$studying}", ['status' => 'completed', 'end_date' => $future])
            ->assertUnprocessable()->assertJsonValidationErrors('end_date');

        // A valid combination works.
        $this->patchJson("/api/v1/me/talent/education/{$studying}", ['status' => 'completed', 'end_date' => MonthDate::thisMonth()->format('Y-m')])
            ->assertOk()->assertJsonPath('data.status', 'completed');

        $this->assertSame('2024-02', MonthDate::format(TalentEducation::findOrFail($studying)->start_date));
    }

    public function test_partial_updates_cannot_set_verification_owner_or_position(): void
    {
        $user = $this->youth();
        $this->actingAs($user);
        $id = $this->createEducation();

        $this->patchJson("/api/v1/me/talent/education/{$id}", [
            'verification_status' => 'verified', 'verified_by' => $user->id, 'position' => 7, 'user_id' => $this->youth()->id,
        ])->assertOk();

        $record = TalentEducation::findOrFail($id);
        $this->assertSame(['self_declared', null, 0, $user->id], [$record->verification_status, $record->verified_by, $record->position, $record->user_id]);
    }

    public function test_partial_patch_of_another_users_record_is_404_before_validation(): void
    {
        $this->actingAs($this->youth());
        $id = $this->createEducation();

        $this->actingAsFresh($this->youth());
        // Even an invalid partial body gets 404, never 422 (no existence leak).
        $this->patchJson("/api/v1/me/talent/education/{$id}", ['status' => 'not-a-status'])->assertNotFound();
        $this->patchJson("/api/v1/me/talent/education/{$id}", ['grade' => 'Hacked'])->assertNotFound();

        $this->assertSame('Merit', TalentEducation::findOrFail($id)->grade);
    }

    public function test_partial_certification_updates(): void
    {
        $this->actingAs($this->youth());
        $id = $this->createCertification();

        $this->patchJson("/api/v1/me/talent/certifications/{$id}", ['credential_id' => 'FA-2'])->assertOk()
            ->assertJsonPath('data.credential_id', 'FA-2')
            ->assertJsonPath('data.name', 'First Aid')
            ->assertJsonPath('data.issued_on', '2020-01')
            ->assertJsonPath('data.credential_url', 'https://example.org/verify/FA-1');

        // Expiry alone, before the stored issue date: refused.
        $this->patchJson("/api/v1/me/talent/certifications/{$id}", ['expires_on' => '2019-12'])
            ->assertUnprocessable()->assertJsonValidationErrors('expires_on');

        // Link alone must still be https.
        $this->patchJson("/api/v1/me/talent/certifications/{$id}", ['credential_url' => 'http://example.org'])
            ->assertUnprocessable()->assertJsonValidationErrors('credential_url');

        // Clearing the expiry makes it non-expiring.
        $this->patchJson("/api/v1/me/talent/certifications/{$id}", ['expires_on' => null])->assertOk()
            ->assertJsonPath('data.expires_on', null)->assertJsonPath('data.is_expired', false);

        $record = TalentCertification::findOrFail($id);
        $this->assertSame(['First Aid', 'Red Cross', 'FA-2', 'self_declared'], [$record->name, $record->issuer, $record->credential_id, $record->verification_status]);
    }

    public function test_a_retired_country_already_on_a_record_survives_a_partial_update(): void
    {
        $this->actingAs($this->youth());
        $kenya = Country::where('iso_alpha2', 'KE')->firstOrFail();
        $id = $this->createEducation(['country_id' => $kenya->id]);
        $kenya->update(['status' => 'retired']);

        $this->patchJson("/api/v1/me/talent/education/{$id}", ['grade' => 'Credit'])->assertOk()
            ->assertJsonPath('data.country.iso_alpha2', 'KE')->assertJsonPath('data.country.active', false);
    }
}
