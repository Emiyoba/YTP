<?php

namespace Tests\Feature\Opportunities;

use App\Models\User;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Documents\Models\Document;
use App\Modules\Documents\Scanning\ScannerUnavailable;
use App\Modules\Documents\Scanning\ScanResult;
use App\Modules\Identity\Models\Role;
use App\Modules\Identity\Services\AccountDeletionService;
use App\Modules\Opportunities\Models\Organisation;
use App\Modules\Opportunities\Models\OrganisationEvidence;
use App\Modules\Opportunities\Models\OrganisationMember;
use App\Modules\Opportunities\Models\OrganisationVerificationEvent;
use App\Modules\Opportunities\Models\OrganisationVerificationRequest;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Documents\DocumentsTestCase;

/**
 * M3.2 (D-102, D-104, M3_PLAN §M3.2): organisation verification. Owners upload evidence and submit;
 * reviewers with `organisations.verify` who are not members decide; every change is in the history.
 */
class VerificationTest extends DocumentsTestCase
{
    private const ORGS = '/api/v1/employer/organisations';

    private const ADMIN = '/api/v1/admin/organisations';

    private const SPA = ['Referer' => 'http://localhost:3000/', 'Accept' => '*/*'];

    private function employer(): User
    {
        return User::factory()->withRoles('employer')->create();
    }

    private function create(User $owner, string $type = 'company', string $name = 'Copperbelt Solar Ltd'): string
    {
        return $this->actingAs($owner)->postJson(self::ORGS, ['name' => $name, 'type' => $type, 'contact_email' => 'hiring@solar.example'])
            ->assertCreated()->json('data.id');
    }

    private function upload(User $owner, string $id, string $kind, ?string $name = null): TestResponse
    {
        return $this->actingAs($owner)->post(self::ORGS."/{$id}/verification/evidence",
            ['kind' => $kind, 'file' => $this->file($name ?? "{$kind}.pdf", $this->pdfBytes($kind))], ['Accept' => 'application/json']);
    }

    private function submit(User $owner, string $id, array $overrides = []): TestResponse
    {
        return $this->actingAs($owner)->postJson(self::ORGS."/{$id}/verification", $overrides + [
            'representative_name' => 'Enock Miyoba', 'representative_position' => 'Managing Director', 'declaration' => true,
        ]);
    }

    /** An organisation with complete company evidence, submitted for review. */
    private function submitted(User $owner): array
    {
        $id = $this->create($owner);
        $this->upload($owner, $id, 'pacra_certificate')->assertCreated();
        $this->upload($owner, $id, 'zra_tpin')->assertCreated();
        $requestId = $this->submit($owner, $id)->assertCreated()->json('data.request.id');

        return [$id, $requestId];
    }

    public function test_only_reviewers_reach_the_verification_queue_and_it_grants_no_registry_access(): void
    {
        $this->getJson(self::ADMIN)->assertUnauthorized();
        foreach (['youth', 'employer', 'iaz_catalogue_editor', 'registry_officer', 'verification_officer'] as $role) {
            $this->actingAs(User::factory()->withRoles($role)->create())->getJson(self::ADMIN)->assertForbidden();
        }
        foreach (['iaz_staff', 'iaz_admin', 'super_admin'] as $role) {
            $staff = User::factory()->withRoles($role)->create();
            $this->actingAs($staff)->getJson(self::ADMIN)->assertOk()->assertJsonPath('data', []);
            $this->assertTrue($staff->hasPermission('organisations.verify'));
            $this->assertFalse($staff->hasPermission('talent.registry.view') || $staff->hasPermission('talent.registry.documents.view'));
        }
        $staff = User::factory()->withRoles('iaz_staff')->create();
        $this->assertTrue($staff->hasPermission('role_requests.review'), 'D-102 item D8: YTP Staff reviews role requests');
        $this->actingAs($staff)->postJson('/api/v1/admin/registry/search', ['query' => 'a', 'reason_code' => 'verification', 'reason' => 'Checking'])->assertForbidden();
    }

    public function test_the_checklist_follows_the_organisation_type_and_recruiters_see_only_the_status(): void
    {
        $owner = $this->employer();
        $id = $this->create($owner, 'informal', 'Mwila Tailoring');
        $data = $this->actingAs($owner)->getJson(self::ORGS."/{$id}/verification")->assertOk()->json('data');
        $this->assertSame(['unverified', true, false], [$data['status'], $data['can_submit'], $data['locked']]);
        $this->assertSame(['trading_licence_or_tpin', 'reference', 'other'], array_column($data['checklist'], 'kind'));
        $this->assertSame([true, true, false], array_column($data['checklist'], 'required'));

        $this->upload($owner, $id, 'pacra_certificate')->assertUnprocessable()->assertJsonValidationErrors('kind');
        $this->upload($owner, $id, 'reference', 'reference.exe')->assertUnprocessable()->assertJsonValidationErrors('file');
        $this->upload($owner, $id, 'reference')->assertCreated()->assertJsonPath('data.evidence.0.status', 'clean')
            ->assertJsonPath('data.checklist.1.provided', true);
        $this->assertSame('organisation_evidence', Document::sole()->purpose);
        $this->assertSame(0, Document::visibleTo($owner->id)->count(), 'Evidence never appears in the Documents tab');

        $recruiter = $this->employer();
        OrganisationMember::create(['organisation_id' => $id, 'user_id' => $recruiter->id, 'role' => 'recruiter', 'joined_at' => now()]);
        $seen = $this->actingAs($recruiter)->getJson(self::ORGS."/{$id}/verification")->assertOk()->json('data');
        $this->assertSame(['unverified', false, []], [$seen['status'], $seen['can_submit'], $seen['evidence']]);
        $this->upload($recruiter, $id, 'reference')->assertForbidden();
        $this->submit($recruiter, $id)->assertForbidden();
        $this->actingAs($this->employer())->getJson(self::ORGS."/{$id}/verification")->assertNotFound();
    }

    public function test_submission_needs_every_required_document_clean_and_the_declaration(): void
    {
        $owner = $this->employer();
        $id = $this->create($owner);
        $this->submit($owner, $id, ['declaration' => false, 'representative_name' => ''])->assertUnprocessable()
            ->assertJsonValidationErrors(['declaration', 'representative_name']);
        $this->submit($owner, $id)->assertUnprocessable()->assertJsonValidationErrors('evidence');

        $this->upload($owner, $id, 'pacra_certificate')->assertCreated();
        $this->assertStringContainsString('ZRA TPIN', $this->submit($owner, $id)->assertUnprocessable()->json('errors.evidence.0'));

        $this->useScanner(new ScannerUnavailable('down'));
        $this->upload($owner, $id, 'zra_tpin')->assertCreated()->assertJsonPath('data.evidence.1.status', 'failed');
        $this->assertStringContainsString('could not be checked', $this->submit($owner, $id)->assertUnprocessable()->json('errors.evidence.0'));
        $failed = OrganisationEvidence::where('kind', 'zra_tpin')->sole();
        $this->actingAs($owner)->deleteJson(self::ORGS."/{$id}/verification/evidence/{$failed->id}")->assertOk()->assertJsonCount(1, 'data.evidence');
        $this->assertNotNull(Document::find($failed->document_id)->deleted_at, 'Removing evidence deletes its file (tombstone kept)');

        $this->useScanner(ScanResult::clean());
        $this->upload($owner, $id, 'zra_tpin')->assertCreated();
        $data = $this->submit($owner, $id, ['representative_name' => "  Enock\u{0007} Miyoba "])->assertCreated()->json('data');
        $this->assertSame(['pending', false, true], [$data['status'], $data['can_submit'], $data['locked']]);
        $this->assertSame(['pending', 'Enock Miyoba', 'Managing Director'], [$data['request']['status'], $data['request']['representative_name'], $data['request']['representative_position']]);

        $request = OrganisationVerificationRequest::sole();
        $this->assertSame(['pacra_certificate', 'zra_tpin'], array_column($request->evidence, 'kind'));
        $this->assertSame('v1', $request->declaration_version);
        $this->assertSame([['unverified', 'pending', $owner->id]], OrganisationVerificationEvent::get(['from_status', 'to_status', 'actor_id'])->map(fn ($e) => array_values($e->toArray()))->all());
        $this->assertEquals(['organisation_id' => $id, 'request_id' => $request->id, 'evidence' => 2], AuditLog::where('action', 'organisation.verification_submitted')->sole()->metadata);

        $this->submit($owner, $id)->assertStatus(409);
        $this->upload($owner, $id, 'other')->assertStatus(409);
        $this->actingAs($owner)->deleteJson(self::ORGS."/{$id}/verification/evidence/{$failed->id}")->assertStatus(409);
    }

    public function test_name_and_type_are_fixed_while_under_review_or_verified(): void
    {
        $owner = $this->employer();
        [$id] = $this->submitted($owner);
        $this->actingAs($owner)->patchJson(self::ORGS."/{$id}", ['name' => 'Another Name Ltd'])->assertUnprocessable()->assertJsonValidationErrors('name');
        $this->actingAs($owner)->patchJson(self::ORGS."/{$id}", ['type' => 'ngo'])->assertUnprocessable()->assertJsonValidationErrors('type');
        $this->actingAs($owner)->patchJson(self::ORGS."/{$id}", ['name' => 'Copperbelt Solar Ltd', 'town' => 'Ndola'])->assertOk()->assertJsonPath('data.town', 'Ndola');
    }

    public function test_an_owner_can_withdraw_a_pending_request(): void
    {
        $owner = $this->employer();
        [$id, $requestId] = $this->submitted($owner);
        $data = $this->actingAs($owner)->deleteJson(self::ORGS."/{$id}/verification")->assertOk()->json('data');
        $this->assertSame(['unverified', 'withdrawn', 'Withdrawn by the organisation.'], [$data['status'], $data['request']['status'], $data['history'][0]['reason']]);
        $this->actingAs($owner)->deleteJson(self::ORGS."/{$id}/verification")->assertStatus(409);

        $reviewer = User::factory()->withRoles('iaz_staff')->create();
        $this->actingAs($reviewer)->postJson(self::ADMIN."/{$id}/verification/decision", ['request_id' => $requestId, 'decision' => 'verified', 'reason' => 'Documents match PACRA'])
            ->assertStatus(409);
        $this->actingAs($owner)->patchJson(self::ORGS."/{$id}", ['name' => 'Renamed Ltd'])->assertOk();
    }

    public function test_a_reviewer_verifies_an_organisation_and_the_owner_sees_it(): void
    {
        $owner = $this->employer();
        [$id, $requestId] = $this->submitted($owner);
        $reviewer = User::factory()->withRoles('iaz_staff')->create();

        $queue = $this->actingAs($reviewer)->getJson(self::ADMIN)->assertOk()->json('data');
        $this->assertSame([[$id, 'pending', 1]], array_map(fn ($o) => [$o['id'], $o['verification_status'], $o['owners_count']], $queue));
        $detail = $this->actingAs($reviewer)->getJson(self::ADMIN."/{$id}")->assertOk()->json('data');
        $this->assertSame([$requestId, 'Enock Miyoba', false], [$detail['request']['id'], $detail['request']['representative_name'], $detail['is_member']]);
        $this->assertSame(OrganisationVerificationRequest::DECLARATION, $detail['request']['declaration']);
        $this->assertSame([$owner->email], array_column($detail['owners'], 'email'));
        $this->assertSame(['clean', 'clean'], array_column($detail['evidence'], 'status'));

        $decide = fn (array $body) => $this->actingAs($reviewer)->postJson(self::ADMIN."/{$id}/verification/decision", $body);
        $decide(['request_id' => $requestId, 'decision' => 'approved', 'reason' => 'x'])->assertUnprocessable()->assertJsonValidationErrors(['decision', 'reason']);
        $decide(['request_id' => (string) Str::uuid(), 'decision' => 'verified', 'reason' => 'Documents match'])->assertStatus(409);
        $decide(['request_id' => $requestId, 'decision' => 'verified', 'reason' => 'PACRA and TPIN match the register.'])->assertOk()
            ->assertJsonPath('data.organisation.verification.status', 'verified')->assertJsonPath('data.request.reviewer', $reviewer->email);
        $decide(['request_id' => $requestId, 'decision' => 'rejected', 'reason' => 'Too late'])->assertStatus(409);

        $organisation = Organisation::findOrFail($id);
        $this->assertTrue($organisation->isVerified());
        $this->assertEqualsWithDelta(now()->addMonths(12)->timestamp, $organisation->verification_expires_at->timestamp, 5);
        $mine = $this->actingAs($owner)->getJson(self::ORGS."/{$id}/verification")->json('data');
        $this->assertSame(['verified', null], [$mine['status'], $mine['history'][0]['reason']], 'The approval note stays internal');
        $this->assertNotNull($this->actingAs($owner)->getJson(self::ORGS."/{$id}")->json('data.verification.verified_at'));
        $this->upload($owner, $id, 'other')->assertStatus(409);
        $this->assertEquals(['organisation_id' => $id, 'request_id' => $requestId, 'decision' => 'verified'], AuditLog::where('action', 'organisation.verification_decided')->sole()->metadata);
    }

    public function test_changes_requested_and_rejection_reasons_reach_the_owner_who_can_apply_again(): void
    {
        $owner = $this->employer();
        [$id, $first] = $this->submitted($owner);
        $reviewer = User::factory()->withRoles('iaz_admin')->create();
        $this->actingAs($reviewer)->postJson(self::ADMIN."/{$id}/verification/decision", ['request_id' => $first, 'decision' => 'changes_requested', 'reason' => 'The TPIN certificate is unreadable.'])->assertOk();

        $data = $this->actingAs($owner)->getJson(self::ORGS."/{$id}/verification")->json('data');
        $this->assertSame(['changes_requested', true, 'The TPIN certificate is unreadable.'], [$data['status'], $data['can_submit'], $data['request']['decision_reason']]);
        $tpin = OrganisationEvidence::where('kind', 'zra_tpin')->sole();
        $this->actingAs($owner)->deleteJson(self::ORGS."/{$id}/verification/evidence/{$tpin->id}")->assertOk();
        $this->upload($owner, $id, 'zra_tpin')->assertCreated();
        $second = $this->submit($owner, $id)->assertCreated()->json('data.request.id');
        $this->assertNotSame($first, $second);

        $this->actingAs($reviewer)->postJson(self::ADMIN."/{$id}/verification/decision", ['request_id' => $second, 'decision' => 'rejected', 'reason' => 'Not registered with PACRA.'])->assertOk();
        $data = $this->actingAs($owner)->getJson(self::ORGS."/{$id}/verification")->json('data');
        $this->assertSame(['rejected', true], [$data['status'], $data['can_submit']]);
        $this->assertSame(['rejected', 'pending', 'changes_requested', 'pending'], array_column($data['history'], 'to'));
        $this->assertSame('Not registered with PACRA.', $data['history'][0]['reason']);
        $this->submit($owner, $id)->assertCreated();

        $history = $this->actingAs($reviewer)->getJson(self::ADMIN."/{$id}")->json('data.history');
        $this->assertSame([$owner->email, $reviewer->email, $owner->email, $reviewer->email, $owner->email], array_column($history, 'actor'));
    }

    public function test_a_reviewer_cannot_decide_on_their_own_organisation(): void
    {
        $reviewer = User::factory()->withRoles('iaz_staff', 'employer')->create();
        [$id, $requestId] = $this->submitted($reviewer);
        $this->actingAs($reviewer)->getJson(self::ADMIN."/{$id}")->assertOk()->assertJsonPath('data.is_member', true);
        $this->actingAs($reviewer)->postJson(self::ADMIN."/{$id}/verification/decision", ['request_id' => $requestId, 'decision' => 'verified', 'reason' => 'Looks right'])
            ->assertForbidden();
        $this->assertSame('pending', Organisation::findOrFail($id)->verification_status);
    }

    public function test_evidence_opens_only_for_owners_and_reviewers_through_signed_session_bound_links(): void
    {
        $owner = $this->employer();
        [$id] = $this->submitted($owner);
        $evidence = OrganisationEvidence::where('kind', 'pacra_certificate')->sole();
        $recruiter = $this->employer();
        OrganisationMember::create(['organisation_id' => $id, 'user_id' => $recruiter->id, 'role' => 'recruiter', 'joined_at' => now()]);
        $this->actingAs($recruiter)->postJson(self::ORGS."/{$id}/verification/evidence/{$evidence->id}/download")->assertForbidden();

        $url = $this->actingAs($owner)->postJson(self::ORGS."/{$id}/verification/evidence/{$evidence->id}/download")->assertOk()->json('data.url');
        $response = $this->actingAsFresh($owner)->get($url, self::SPA)->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff')->assertHeader('Cache-Control', 'no-store, private');
        $this->assertSame($this->pdfBytes('pacra_certificate'), $response->streamedContent());
        $this->actingAsFresh($recruiter)->get($url, self::SPA)->assertNotFound();
        $this->actingAsFresh($owner)->get($url.'x', self::SPA)->assertForbidden();

        $reviewer = User::factory()->withRoles('iaz_staff')->create();
        $this->actingAs(User::factory()->withRoles('registry_officer')->create())->postJson(self::ADMIN."/{$id}/evidence/{$evidence->id}/access")->assertForbidden();
        $link = $this->actingAs($reviewer)->postJson(self::ADMIN."/{$id}/evidence/{$evidence->id}/access")->assertOk()->json('data');
        $this->assertSame('pacra_certificate.pdf', $link['name']);
        $this->actingAsFresh($reviewer)->get($link['url'], self::SPA)->assertOk();
        $this->actingAsFresh($owner)->get($link['url'], self::SPA)->assertNotFound(); // a link works only for the person it was issued to
        $viewed = AuditLog::where('action', 'organisation.evidence_viewed')->sole();
        $this->assertSame($reviewer->id, $viewed->actor_id);
        $this->assertEquals(['organisation_id' => $id, 'evidence_id' => $evidence->id, 'document_id' => $evidence->document_id], $viewed->metadata);

        $this->travel(6)->minutes();
        $this->actingAsFresh($reviewer)->get($link['url'], self::SPA)->assertForbidden();
    }

    public function test_verifications_expire_after_twelve_months(): void
    {
        $owner = $this->employer();
        [$id, $requestId] = $this->submitted($owner);
        $reviewer = User::factory()->withRoles('iaz_staff')->create();
        $this->actingAs($reviewer)->postJson(self::ADMIN."/{$id}/verification/decision", ['request_id' => $requestId, 'decision' => 'verified', 'reason' => 'All documents match.'])->assertOk();

        $this->travel(12)->months();
        $this->travel(1)->days();
        $this->assertSame('expired', $this->actingAs($owner)->getJson(self::ORGS."/{$id}")->json('data.verification.status'), 'Shown as expired even before the daily run');
        Artisan::call('ytp:organisations-expire-verifications');
        $organisation = Organisation::findOrFail($id);
        $this->assertSame('expired', $organisation->verification_status);
        $event = OrganisationVerificationEvent::latest('created_at')->first();
        $this->assertSame(['verified', 'expired', null], [$event->from_status, $event->to_status, $event->actor_id]);
        $this->assertSame(1, AuditLog::where('action', 'organisation.verification_expired')->count());
        $this->assertTrue($this->actingAs($owner)->getJson(self::ORGS."/{$id}/verification")->json('data.can_submit'));
        Artisan::call('ytp:organisations-expire-verifications');
        $this->assertSame(1, AuditLog::where('action', 'organisation.verification_expired')->count(), 'Idempotent');
    }

    public function test_employer_role_requests_show_the_applicants_organisations(): void
    {
        $applicant = $this->employer();
        $id = $this->create($applicant);
        $applicant->roles()->detach();
        $applicant->roles()->attach(Role::where('slug', 'youth')->value('id'));
        $this->actingAs($applicant->fresh())->postJson('/api/v1/me/role-requests', ['role' => 'employer'])->assertCreated();

        $staff = User::factory()->withRoles('iaz_staff')->create();
        $this->actingAs($staff)->getJson('/api/v1/admin/role-requests')->assertOk()
            ->assertJsonPath('data.0.organisations', [['id' => $id, 'name' => 'Copperbelt Solar Ltd', 'role' => 'owner', 'verification_status' => 'unverified']]);
        $requestId = $this->actingAs($staff)->getJson('/api/v1/admin/role-requests')->json('data.0.id');
        $this->actingAs($staff)->postJson("/api/v1/admin/role-requests/{$requestId}/approve")->assertOk()->assertJsonPath('data.status', 'approved');
    }

    public function test_deleting_the_organisation_or_the_account_removes_the_evidence_files(): void
    {
        $owner = $this->employer();
        $id = $this->create($owner);
        $this->upload($owner, $id, 'pacra_certificate')->assertCreated();
        $document = OrganisationEvidence::sole()->document_id;
        $this->actingAs($owner)->deleteJson(self::ORGS."/{$id}", ['confirm_name' => 'Copperbelt Solar Ltd'])->assertNoContent();
        $this->assertNotNull(Document::find($document)->deleted_at);
        $this->assertSame(0, OrganisationEvidence::count());

        // A member who leaves keeps ownership of what they uploaded; when the organisation goes with the
        // last member's account, those files go too.
        $other = $this->employer();
        $last = $this->employer();
        $id = $this->create($other, 'ngo', 'Kafue Youth Trust');
        $this->upload($other, $id, 'ngo_registration')->assertCreated();
        $doc = OrganisationEvidence::sole()->document_id;
        OrganisationMember::create(['organisation_id' => $id, 'user_id' => $last->id, 'role' => 'owner', 'joined_at' => now()]);
        $this->actingAs($other)->deleteJson(self::ORGS."/{$id}/members/".OrganisationMember::where('user_id', $other->id)->value('id'))->assertNoContent();
        app(AccountDeletionService::class)->delete($last);
        $this->assertNull(Organisation::find($id));
        $this->assertNotNull(Document::find($doc)->deleted_at);
        $this->assertFalse($this->disk()->exists("users/{$other->id}/documents/{$doc}"));
    }
}
