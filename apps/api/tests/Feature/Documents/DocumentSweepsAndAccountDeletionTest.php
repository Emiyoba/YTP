<?php

namespace Tests\Feature\Documents;

use App\Modules\Audit\Models\AuditLog;
use App\Modules\Documents\Jobs\ScanDocument;
use App\Modules\Documents\Models\Document;
use App\Modules\Identity\Services\AccountDeletionService;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Mockery;

/**
 * Scheduled sweeps and account deletion (D-039, D-088 items 4, 7 and 9).
 */
class DocumentSweepsAndAccountDeletionTest extends DocumentsTestCase
{
    public function test_stalled_scans_are_requeued_and_documents_pending_for_a_day_fail(): void
    {
        Queue::fake();
        $owner = $this->youth();
        $stalled = $this->document($owner);
        DB::table('documents')->where('id', $stalled->id)->update(['updated_at' => now()->subMinutes(31)]);
        $recent = $this->document($owner);
        $old = $this->document($owner, ['created_at' => now()->subHours(25)]);
        $clean = $this->document($owner, ['scan_status' => Document::CLEAN, 'scanned_at' => now(), 'created_at' => now()->subDays(3)]);

        $this->artisan('ytp:documents-requeue-stale')->assertSuccessful();

        Queue::assertPushed(ScanDocument::class, fn (ScanDocument $job) => $job->documentId === $stalled->id);
        Queue::assertNotPushed(ScanDocument::class, fn (ScanDocument $job) => $job->documentId === $recent->id);
        $this->assertSame(Document::FAILED, $old->fresh()->scan_status);
        $this->assertSame(Document::CLEAN, $clean->fresh()->scan_status, 'Nothing is ever marked clean or changed once clean.');
        $this->assertEquals(['document_id' => $old->id, 'reason' => 'pending_too_long'], AuditLog::where('action', 'document.scan_failed')->sole()->metadata);
    }

    public function test_orphaned_files_older_than_an_hour_are_purged_and_live_files_kept(): void
    {
        $owner = $this->youth();
        $live = $this->document($owner);
        $orphanOld = "users/{$owner->id}/documents/0190a3a2-0000-7000-8000-000000000001";
        $orphanNew = "users/{$owner->id}/documents/0190a3a2-0000-7000-8000-000000000002";
        $this->disk()->put($orphanOld, 'x');
        $this->disk()->put($orphanNew, 'x');
        touch($this->disk()->path($orphanOld), now()->subHours(2)->getTimestamp());
        touch($this->disk()->path($live->storage_key), now()->subHours(2)->getTimestamp());

        $this->artisan('ytp:documents-purge-orphans')->assertSuccessful();

        $this->assertFalse($this->disk()->exists($orphanOld));
        $this->assertTrue($this->disk()->exists($orphanNew), 'Possibly an upload in progress: kept.');
        $this->assertTrue($this->disk()->exists($live->storage_key));
    }

    public function test_a_file_that_cannot_be_removed_is_not_counted_and_does_not_stop_the_sweep(): void
    {
        $owner = $this->youth();
        [$refused, $throws, $removable] = array_map(fn (string $n) => "users/{$owner->id}/documents/0190a3a2-0000-7000-8000-00000000000{$n}", ['1', '2', '3']);
        $disk = Mockery::mock(Filesystem::class);
        $disk->shouldReceive('allFiles')->with('users')->andReturn([$refused, $throws, $removable]);
        $disk->shouldReceive('allFiles')->with('organisations')->andReturn([]);
        $disk->shouldReceive('lastModified')->andReturn(now()->subHours(2)->getTimestamp());
        $disk->shouldReceive('delete')->with($refused)->once()->andReturn(false);
        $disk->shouldReceive('delete')->with($throws)->once()->andThrow(new \RuntimeException("storage down for {$throws}"));
        $disk->shouldReceive('delete')->with($removable)->once()->andReturn(true);
        Storage::shouldReceive('disk')->andReturn($disk);
        Log::spy();

        $this->artisan('ytp:documents-purge-orphans')
            ->expectsOutput('Removed 1 orphaned files; kept 0; could not remove 2.')
            ->assertFailed();

        // Each failure is logged once, by document id and reason only (no key, user id or exception message).
        Log::shouldHaveReceived('warning')->twice();
        foreach ([[$refused, 'refused'], [$throws, \RuntimeException::class]] as [$key, $reason]) {
            Log::shouldHaveReceived('warning', ['Orphaned document file could not be removed', ['document_id' => basename($key), 'reason' => $reason]])->once();
        }
    }

    public function test_documents_failed_for_thirty_days_lose_their_file_and_keep_a_tombstone(): void
    {
        $owner = $this->youth();
        $expired = $this->document($owner, ['scan_status' => Document::FAILED]);
        DB::table('documents')->where('id', $expired->id)->update(['updated_at' => now()->subDays(31)]);
        $recent = $this->document($owner, ['scan_status' => Document::FAILED]);
        $key = $expired->storage_key;

        $this->artisan('ytp:documents-expire-failed')->assertSuccessful();

        $tombstone = $expired->fresh();
        $this->assertNotNull($tombstone->deleted_at);
        $this->assertNull($tombstone->storage_key);
        $this->assertFalse($this->disk()->exists($key));
        $this->assertNull($recent->fresh()->deleted_at);
    }

    public function test_a_failed_document_updated_after_selection_is_not_expired(): void
    {
        $owner = $this->youth();
        $document = $this->document($owner, ['scan_status' => Document::FAILED]);
        DB::table('documents')->where('id', $document->id)->update(['updated_at' => now()->subDays(31)]);
        $key = $document->storage_key;

        // Right after the command selects its candidates, the document changes (as a concurrent
        // retry or other update would), so it is no longer older than the threshold.
        $touched = false;
        DB::listen(function (QueryExecuted $query) use (&$touched, $document) {
            if (! $touched && str_starts_with($query->sql, 'select "id", "storage_key" from "documents"')) {
                $touched = true;
                DB::table('documents')->where('id', $document->id)->update(['updated_at' => now()]);
            }
        });

        $this->artisan('ytp:documents-expire-failed')->expectsOutput('Expired 0 failed documents.')->assertSuccessful();

        $this->assertTrue($touched, 'The change happened between selection and update.');
        $fresh = $document->fresh();
        $this->assertNull($fresh->deleted_at);
        $this->assertSame($key, $fresh->storage_key);
        $this->assertTrue($this->disk()->exists($key));
        $this->assertSame(0, AuditLog::where('action', 'document.expired')->count());
    }

    public function test_account_deletion_keeps_tombstones_without_personal_data_and_removes_the_files(): void
    {
        $owner = $this->youth();
        $other = $this->youth();
        $clean = $this->document($owner, ['scan_status' => Document::CLEAN, 'scanned_at' => now()]);
        $pending = $this->document($owner);
        $deleted = $this->document($owner, ['deleted_at' => now()->subDay(), 'storage_key' => null]);
        $infected = $this->document($owner, ['scan_status' => Document::INFECTED, 'scanned_at' => now(), 'storage_key' => null, 'threat_name' => 'Win.Test.EICAR_HDB-1']);
        $kept = $this->document($other);

        app(AccountDeletionService::class)->delete($owner);

        $this->assertNull($owner->fresh());
        foreach ([$clean, $pending, $deleted, $infected] as $document) {
            $tombstone = Document::findOrFail($document->id);
            $this->assertNull($tombstone->user_id);
            $this->assertNull($tombstone->original_name);
            $this->assertNull($tombstone->sha256);
            $this->assertNull($tombstone->storage_key);
            $this->assertNotNull($tombstone->deleted_at);
            // Minimum kept: what kind of file it was, when, and its security outcome.
            $this->assertSame($document->extension, $tombstone->extension);
            $this->assertSame($document->size_bytes, $tombstone->size_bytes);
            $this->assertSame($document->scan_status, $tombstone->scan_status);
        }
        $this->assertEquals($deleted->deleted_at, Document::findOrFail($deleted->id)->deleted_at, 'An earlier deletion time is kept.');
        $this->assertSame('Win.Test.EICAR_HDB-1', Document::findOrFail($infected->id)->threat_name);
        $this->assertSame([$kept->storage_key], $this->disk()->allFiles('users'));
        $this->assertSame($other->id, $kept->fresh()->user_id);
        $this->assertSame(4, AuditLog::where('action', 'identity.account_deleted')->sole()->metadata['documents_tombstoned']);
    }
}
