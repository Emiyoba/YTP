<?php

namespace Tests\Feature\Opportunities;

use App\Models\User;
use App\Modules\Opportunities\Models\Organisation;
use App\Modules\Opportunities\Models\OrganisationEvidence;
use App\Modules\Opportunities\Models\OrganisationMember;
use App\Modules\Opportunities\Models\OrganisationVerificationEvent;
use App\Modules\Opportunities\Models\OrganisationVerificationRequest;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Documents\DocumentsTestCase;

/** M3.2 database guards (migration 900200): they hold even if the API is bypassed. */
class VerificationDatabaseGuardTest extends DocumentsTestCase
{
    private function organisation(): Organisation
    {
        $owner = User::factory()->withRoles('employer')->create();
        $organisation = Organisation::create(['name' => 'Guard Ltd', 'type' => 'company', 'contact_email' => 'a@example.org']);
        OrganisationMember::create(['organisation_id' => $organisation->id, 'user_id' => $owner->id, 'role' => 'owner', 'joined_at' => now()]);

        return $organisation->fresh();
    }

    private function refused(callable $statement, string $message): void
    {
        try {
            DB::transaction($statement);
            $this->fail("Allowed, expected: {$message}");
        } catch (QueryException $e) {
            $this->assertStringContainsString($message, $e->getMessage());
        }
    }

    private function setStatus(Organisation $organisation, string $to, array $extra = []): void
    {
        DB::table('organisations')->where('id', $organisation->id)->update(['verification_status' => $to] + $extra);
    }

    public function test_only_allowed_status_changes_happen(): void
    {
        $organisation = $this->organisation();
        $this->assertSame('unverified', $organisation->verification_status);
        $verified = ['verified_at' => now(), 'verification_expires_at' => now()->addYear()];
        $this->refused(fn () => $this->setStatus($organisation, 'verified', $verified), 'Verification status cannot move from unverified to verified');
        $this->refused(fn () => $this->setStatus($organisation, 'suspended'), 'Verification status cannot move');
        $this->refused(fn () => $this->setStatus($organisation, 'approved'), 'Verification status cannot move from unverified to approved');

        $this->setStatus($organisation, 'pending');
        $this->refused(fn () => $this->setStatus($organisation, 'verified'), 'organisations_verified_dates_check');
        $this->setStatus($organisation, 'verified', $verified);
        $this->refused(fn () => $this->setStatus($organisation, 'pending'), 'Verification status cannot move from verified to pending');
        $this->setStatus($organisation, 'expired');
        $this->setStatus($organisation, 'pending');
        $this->setStatus($organisation, 'rejected');
        $this->setStatus($organisation, 'pending');
        $this->setStatus($organisation, 'unverified');

        $this->refused(fn () => DB::table('organisations')->insert([
            'id' => (string) Str::uuid(), 'name' => 'Fresh Ltd', 'type' => 'company', 'contact_email' => 'a@example.org',
            'verification_status' => 'verified', 'verified_at' => now(), 'verification_expires_at' => now()->addYear(), 'created_at' => now(), 'updated_at' => now(),
        ]), 'A new organisation starts unverified');
    }

    public function test_requests_are_decided_once_and_one_is_open_at_a_time(): void
    {
        $organisation = $this->organisation();
        $make = fn (array $extra = []) => OrganisationVerificationRequest::create($extra + [
            'organisation_id' => $organisation->id, 'representative_name' => 'Enock Miyoba', 'representative_position' => 'Director',
            'declaration_version' => 'v1', 'evidence' => [], 'status' => 'pending',
        ]);
        $request = $make();
        $this->refused(fn () => $make(), 'organisation_verification_requests_open_unique');
        $this->refused(fn () => $make(['status' => 'rejected', 'decided_at' => now()]), 'organisation_verification_requests_reason_check');
        $this->refused(fn () => $make(['status' => 'withdrawn']), 'organisation_verification_requests_decided_check');
        $this->refused(fn () => $make(['representative_name' => ' ', 'status' => 'withdrawn', 'decided_at' => now()]), 'organisation_verification_requests_representative_check');
        $this->refused(fn () => DB::table('organisation_verification_requests')->where('id', $request->id)->update(['representative_name' => 'Someone Else']), 'A submitted verification request cannot change');

        DB::table('organisation_verification_requests')->where('id', $request->id)->update(['status' => 'verified', 'decided_at' => now(), 'decision_reason' => 'Matches']);
        $this->refused(fn () => DB::table('organisation_verification_requests')->where('id', $request->id)->update(['status' => 'rejected', 'decision_reason' => 'Changed mind']), 'A decided verification request cannot change');
        $this->refused(fn () => DB::table('organisation_verification_requests')->where('id', $request->id)->update(['decision_reason' => 'Edited']), 'A decided verification request cannot change');
    }

    public function test_history_is_append_only_until_the_organisation_is_deleted(): void
    {
        $organisation = $this->organisation();
        $actor = User::factory()->withRoles('iaz_staff')->create();
        $event = OrganisationVerificationEvent::create(['organisation_id' => $organisation->id, 'from_status' => 'unverified', 'to_status' => 'pending', 'actor_id' => $actor->id, 'reason' => null]);
        $this->refused(fn () => DB::table('organisation_verification_events')->where('id', $event->id)->update(['to_status' => 'verified']), 'Verification history cannot change');
        $this->refused(fn () => DB::table('organisation_verification_events')->where('id', $event->id)->delete(), 'Verification history is kept');

        DB::table('organisation_verification_events')->where('id', $event->id)->update(['actor_id' => null]);
        $this->assertNull($event->fresh()->actor_id, 'A deleted account is cleared (SET NULL)');

        DB::table('organisations')->where('id', $organisation->id)->delete();
        $this->assertSame(0, OrganisationVerificationEvent::count(), 'History goes with the organisation');
    }

    public function test_evidence_is_an_organisation_evidence_document_of_a_known_kind(): void
    {
        $organisation = $this->organisation();
        $owner = User::factory()->create();
        $evidence = $this->document($owner, ['purpose' => 'organisation_evidence']);
        $talent = $this->document($owner);
        $this->refused(fn () => OrganisationEvidence::create(['organisation_id' => $organisation->id, 'document_id' => $talent->id, 'kind' => 'zra_tpin']), 'Only organisation evidence documents');
        $this->refused(fn () => OrganisationEvidence::create(['organisation_id' => $organisation->id, 'document_id' => $evidence->id, 'kind' => 'passport']), 'organisation_evidence_kind_check');
        $row = OrganisationEvidence::create(['organisation_id' => $organisation->id, 'document_id' => $evidence->id, 'kind' => 'zra_tpin']);
        $this->refused(fn () => DB::table('organisation_evidence')->where('id', $row->id)->update(['kind' => 'pacra_certificate']), 'Evidence cannot be moved or relabelled');
        $this->refused(fn () => $this->document($owner, ['purpose' => 'organisation_evidence', 'extension' => 'docx', 'mime_type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document']), 'documents_check_2');
    }
}
