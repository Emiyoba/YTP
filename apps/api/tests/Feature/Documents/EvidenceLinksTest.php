<?php

namespace Tests\Feature\Documents;

use App\Models\User;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Documents\Models\Document;
use App\Modules\Documents\Models\TalentEvidence;
use App\Modules\Identity\Services\AccountDeletionService;
use App\Modules\Talent\Models\TalentCertification;
use App\Modules\Talent\Models\TalentEducation;
use App\Modules\Talent\Models\TalentExperience;
use App\Modules\Talent\Models\TalentProject;
use Illuminate\Database\Eloquent\Model;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Evidence links (M2 Stage 6.3, D-038, D-039, D-088): a youth attaches their own
 * clean documents to their own records; nothing else can be referenced.
 */
class EvidenceLinksTest extends DocumentsTestCase
{
    /** @param  class-string<Model>  $model */
    private function record(User $owner, string $model): Model
    {
        $record = new $model;
        $record->forceFill(match ($model) {
            TalentEducation::class => ['level' => 'bachelors', 'institution_name' => 'University of Zambia', 'qualification' => 'BSc Computer Science', 'status' => 'completed', 'start_date' => '2020-01-01', 'end_date' => '2023-12-01'],
            TalentCertification::class => ['name' => 'Cisco CCNA', 'issuer' => 'Cisco'],
            TalentExperience::class => ['type' => 'internship', 'title' => 'IT intern', 'organisation' => 'ZESCO', 'start_date' => '2025-01-01', 'is_current' => false, 'end_date' => '2025-06-01'],
            TalentProject::class => ['type' => 'academic', 'title' => 'Solar irrigation monitor'],
        } + ['user_id' => $owner->id, 'position' => 0])->save();

        return $record->fresh();
    }

    private function clean(User $owner): Document
    {
        return $this->document($owner, ['scan_status' => Document::CLEAN, 'scanned_at' => now()]);
    }

    private function url(string $collection, Model $record, Document|string $document): string
    {
        $id = $document instanceof Document ? $document->id : $document;

        return "/api/v1/me/talent/{$collection}/{$record->getKey()}/evidence/{$id}";
    }

    /** @return array<string, array{string, class-string<Model>, string}> */
    public static function collections(): array
    {
        return [
            'education' => ['education', TalentEducation::class, 'education'],
            'certification' => ['certifications', TalentCertification::class, 'certification'],
            'experience' => ['experiences', TalentExperience::class, 'experience'],
            'project' => ['projects', TalentProject::class, 'project'],
        ];
    }

    /** @param  class-string<Model>  $model */
    #[DataProvider('collections')]
    public function test_a_clean_document_can_be_attached_listed_and_detached(string $collection, string $model, string $type): void
    {
        $owner = $this->youth();
        $record = $this->record($owner, $model);
        $document = $this->clean($owner);

        $this->actingAs($owner)->putJson($this->url($collection, $record, $document))->assertOk()
            ->assertJsonPath('data.0.document_id', $document->id)
            ->assertJsonPath('data.0.status', 'clean')
            ->assertJsonMissingPath('data.0.storage_key');
        // Attaching again changes nothing.
        $this->actingAs($owner)->putJson($this->url($collection, $record, $document))->assertOk()->assertJsonCount(1, 'data');
        $this->assertSame(1, TalentEvidence::count());

        $listed = $this->actingAs($owner)->getJson("/api/v1/me/talent/{$collection}")->assertOk()->json('data.0.evidence');
        $this->assertSame([$document->id], array_column($listed, 'document_id'));
        $this->assertArrayNotHasKey('storage_key', $listed[0]);
        $this->assertArrayNotHasKey('sha256', $listed[0]);

        $this->assertEquals(['document_id' => $document->id, 'record_type' => $type, 'record_id' => $record->getKey()],
            AuditLog::where('action', 'talent.evidence_attached')->sole()->metadata);

        $this->actingAs($owner)->deleteJson($this->url($collection, $record, $document))->assertNoContent();
        $this->assertSame(0, TalentEvidence::count());
        $this->assertEquals(['document_id' => $document->id, 'record_type' => $type, 'record_id' => $record->getKey()],
            AuditLog::where('action', 'talent.evidence_detached')->sole()->metadata);
        $this->actingAs($owner)->deleteJson($this->url($collection, $record, $document))->assertNotFound();
    }

    public function test_only_clean_documents_can_be_attached(): void
    {
        $owner = $this->youth();
        $record = $this->record($owner, TalentCertification::class);

        foreach ([
            $this->document($owner),
            $this->document($owner, ['scan_status' => Document::FAILED]),
            $this->document($owner, ['scan_status' => Document::INFECTED, 'scanned_at' => now(), 'storage_key' => null]),
        ] as $document) {
            $this->actingAs($owner)->putJson($this->url('certifications', $record, $document))->assertStatus(409)
                ->assertJsonPath('message', 'Only documents that passed the security check can be attached.');
        }
        $deleted = $this->document($owner, ['scan_status' => Document::CLEAN, 'scanned_at' => now(), 'deleted_at' => now(), 'storage_key' => null]);
        $this->actingAs($owner)->putJson($this->url('certifications', $record, $deleted))->assertNotFound();
        $this->assertSame(0, TalentEvidence::count());
    }

    public function test_another_users_records_and_documents_cannot_be_referenced(): void
    {
        $owner = $this->youth();
        $other = $this->youth();
        $mine = $this->record($owner, TalentProject::class);
        $theirs = $this->record($other, TalentProject::class);
        $myDocument = $this->clean($owner);
        $theirDocument = $this->clean($other);

        $this->actingAs($owner)->putJson($this->url('projects', $mine, $theirDocument))->assertNotFound();
        $this->actingAs($owner)->putJson($this->url('projects', $theirs, $myDocument))->assertNotFound();
        $this->actingAs($owner)->putJson("/api/v1/me/talent/projects/{$mine->id}/evidence/not-a-uuid")->assertNotFound();
        $this->actingAs($owner)->putJson("/api/v1/me/talent/links/{$mine->id}/evidence/{$myDocument->id}")->assertNotFound();
        $this->assertSame(0, TalentEvidence::count());

        // Someone else's link cannot be removed either.
        $this->actingAs($other)->putJson($this->url('projects', $theirs, $theirDocument))->assertOk();
        $this->actingAs($owner)->deleteJson($this->url('projects', $theirs, $theirDocument))->assertNotFound();
        $this->assertSame(1, TalentEvidence::count());
    }

    public function test_a_record_holds_at_most_five_documents(): void
    {
        $owner = $this->youth();
        $record = $this->record($owner, TalentEducation::class);
        for ($i = 0; $i < TalentEvidence::MAX_PER_RECORD; $i++) {
            $this->actingAs($owner)->putJson($this->url('education', $record, $this->clean($owner)))->assertOk();
        }

        $this->actingAs($owner)->putJson($this->url('education', $record, $this->clean($owner)))
            ->assertUnprocessable()->assertJsonPath('errors.document.0', 'You can attach up to 5 documents to each record.');
        $this->assertSame(5, TalentEvidence::count());
    }

    public function test_a_document_in_use_cannot_be_deleted_until_it_is_detached(): void
    {
        $owner = $this->youth();
        $record = $this->record($owner, TalentExperience::class);
        $document = $this->clean($owner);
        $this->actingAs($owner)->putJson($this->url('experiences', $record, $document))->assertOk();

        $this->actingAs($owner)->getJson('/api/v1/me/documents')->assertJsonPath('data.0.used_in.0.record_id', $record->id);
        $this->actingAs($owner)->deleteJson("/api/v1/me/documents/{$document->id}")->assertStatus(409)
            ->assertJsonPath('used_in.0.record_type', 'experience')
            ->assertJsonPath('used_in.0.record_id', $record->id)
            ->assertJsonPath('used_in.0.label', 'IT intern — ZESCO');
        $this->assertNull($document->fresh()->deleted_at);
        $this->assertTrue($this->disk()->exists($document->storage_key));

        $this->actingAs($owner)->deleteJson($this->url('experiences', $record, $document))->assertNoContent();
        $this->actingAs($owner)->deleteJson("/api/v1/me/documents/{$document->id}")->assertNoContent();
    }

    public function test_deleting_a_record_removes_its_links_but_not_the_document(): void
    {
        $owner = $this->youth();
        $record = $this->record($owner, TalentProject::class);
        $document = $this->clean($owner);
        $this->actingAs($owner)->putJson($this->url('projects', $record, $document))->assertOk();

        $this->actingAs($owner)->deleteJson("/api/v1/me/talent/projects/{$record->id}")->assertNoContent();

        $this->assertSame(0, TalentEvidence::count());
        $this->assertNull($document->fresh()->deleted_at);
        $this->actingAs($owner)->deleteJson("/api/v1/me/documents/{$document->id}")->assertNoContent();
    }

    public function test_account_deletion_removes_links_and_leaves_tombstones(): void
    {
        $owner = $this->youth();
        $record = $this->record($owner, TalentCertification::class);
        $document = $this->clean($owner);
        $this->actingAs($owner)->putJson($this->url('certifications', $record, $document))->assertOk();

        app(AccountDeletionService::class)->delete($owner);

        $this->assertSame(0, TalentEvidence::count());
        $tombstone = Document::findOrFail($document->id);
        $this->assertNull($tombstone->user_id);
        $this->assertNotNull($tombstone->deleted_at);
        $metadata = AuditLog::where('action', 'identity.account_deleted')->sole()->metadata;
        $this->assertSame(1, $metadata['evidence_links_removed']);
        $this->assertSame(1, $metadata['documents_tombstoned']);
    }
}
