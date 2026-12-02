<?php

namespace Tests\Feature\Documents;

use App\Models\User;
use App\Modules\Documents\Models\Document;
use App\Modules\Talent\Models\TalentProject;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The database enforces the evidence rules (migration 600200), so a bug or a
 * direct query cannot attach an unsafe or foreign document.
 */
class EvidenceDatabaseGuardTest extends DocumentsTestCase
{
    private function refused(string $expected, callable $statement): void
    {
        try {
            DB::transaction(fn () => $statement());
            $this->fail("Expected the database to refuse this change with: {$expected}");
        } catch (QueryException $e) {
            $this->assertStringContainsString($expected, $e->getMessage());
        }
    }

    private function project(User $owner): TalentProject
    {
        $record = new TalentProject;
        $record->forceFill(['user_id' => $owner->id, 'type' => 'academic', 'title' => 'Water quality study', 'position' => 0])->save();

        return $record;
    }

    private function link(User $owner, Document $document, TalentProject $record): void
    {
        DB::table('talent_evidence')->insert([
            'id' => (string) Str::uuid7(), 'user_id' => $owner->id, 'document_id' => $document->id,
            'record_type' => 'project', 'record_id' => $record->id,
        ]);
    }

    public function test_only_a_clean_document_of_the_same_user_can_be_linked(): void
    {
        $owner = $this->youth();
        $record = $this->project($owner);

        foreach ([
            $this->document($owner),
            $this->document($owner, ['scan_status' => Document::FAILED]),
            $this->document($owner, ['scan_status' => Document::INFECTED, 'scanned_at' => now(), 'storage_key' => null]),
            $this->document($owner, ['scan_status' => Document::CLEAN, 'scanned_at' => now(), 'deleted_at' => now(), 'storage_key' => null]),
        ] as $document) {
            $this->refused('Only a clean document of the same user can be attached (D-038).', fn () => $this->link($owner, $document, $record));
        }

        // Another user's document (the composite key would also refuse it).
        $foreign = $this->document($this->youth(), ['scan_status' => Document::CLEAN, 'scanned_at' => now()]);
        $this->refused('Only a clean document of the same user can be attached (D-038).', fn () => $this->link($owner, $foreign, $record));
        $this->assertSame(0, DB::table('talent_evidence')->count());
    }

    public function test_the_record_must_belong_to_the_same_user_and_hold_at_most_five(): void
    {
        $owner = $this->youth();
        $theirs = $this->project($this->youth());
        $this->refused('Evidence can only be attached to a record of the same user.',
            fn () => $this->link($owner, $this->document($owner, ['scan_status' => Document::CLEAN, 'scanned_at' => now()]), $theirs));

        $record = $this->project($owner);
        for ($i = 0; $i < 5; $i++) {
            $this->link($owner, $this->document($owner, ['scan_status' => Document::CLEAN, 'scanned_at' => now()]), $record);
        }
        $this->refused('A record can have at most five supporting documents.',
            fn () => $this->link($owner, $this->document($owner, ['scan_status' => Document::CLEAN, 'scanned_at' => now()]), $record));
    }

    public function test_links_never_change_and_a_linked_document_cannot_become_a_tombstone(): void
    {
        $owner = $this->youth();
        $record = $this->project($owner);
        $document = $this->document($owner, ['scan_status' => Document::CLEAN, 'scanned_at' => now()]);
        $this->link($owner, $document, $record);

        $this->refused('Evidence links cannot be changed; remove and attach again.',
            fn () => DB::table('talent_evidence')->update(['record_id' => $this->project($owner)->id]));
        $this->refused('A document attached as evidence cannot be deleted (D-039).',
            fn () => DB::table('documents')->where('id', $document->id)->update(['deleted_at' => now(), 'storage_key' => null]));
        // Account deletion also has to remove the links first.
        $this->refused('A document attached as evidence cannot be deleted (D-039).',
            fn () => DB::table('documents')->where('id', $document->id)->update([
                'user_id' => null, 'original_name' => null, 'sha256' => null, 'storage_key' => null, 'deleted_at' => now(),
            ]));

        // Deleting the record removes its links; the document can then be deleted.
        DB::table('talent_projects')->where('id', $record->id)->delete();
        $this->assertSame(0, DB::table('talent_evidence')->count());
        DB::table('documents')->where('id', $document->id)->update(['deleted_at' => now(), 'storage_key' => null]);
        $this->assertNotNull($document->fresh()->deleted_at);
    }
}
