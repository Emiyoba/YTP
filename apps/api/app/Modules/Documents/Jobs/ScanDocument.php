<?php

namespace App\Modules\Documents\Jobs;

use App\Modules\Audit\AuditLogger;
use App\Modules\Cvs\Services\CvUploads;
use App\Modules\Documents\Models\Document;
use App\Modules\Documents\Scanning\MalwareScanner;
use App\Modules\Documents\Services\DocumentService;
use App\Modules\Documents\Support\StoredFileUnreadable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use League\Flysystem\UnableToReadFile;
use Throwable;

/**
 * Scans one document (D-038, D-088 items 3 and 4). Fails closed:
 * - only a definitive clean verdict makes a document clean;
 * - a detection makes it infected and its stored file is deleted at once;
 * - anything else is retried, and after the last attempt the document is failed.
 *
 * No database lock is held while the file is read from storage or scanned. The
 * verdict is written by a guarded update that only succeeds if the document is
 * still pending, not deleted and still has the same stored file; otherwise the
 * document changed meanwhile (deleted, account deleted) and the result is discarded.
 * The payload carries only the document id.
 */
class ScanDocument implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    /** Three attempts in total, matching the queue worker's --tries=3 (M2_PLAN §1e). */
    public int $tries = 3;

    /** Below the queue's 90-second retry_after, so a running scan is never picked up twice. */
    public int $timeout = 60;

    public int $uniqueFor = 1800;

    public function __construct(public readonly string $documentId)
    {
        $this->onQueue('scans');
    }

    /** @return list<int> */
    public function backoff(): array
    {
        return [30, 120];
    }

    public function uniqueId(): string
    {
        return $this->documentId;
    }

    public function handle(MalwareScanner $scanner, AuditLogger $audit, DocumentService $documents): void
    {
        $document = Document::find($this->documentId);
        if ($document === null || $document->deleted_at !== null || $document->scan_status !== Document::PENDING || $document->storage_key === null) {
            return;
        }
        $key = $document->storage_key;

        // Count the attempt in its own short statement.
        $counted = Document::whereKey($document->id)->where('scan_status', Document::PENDING)->whereNull('deleted_at')
            ->update(['scan_attempts' => DB::raw('scan_attempts + 1'), 'updated_at' => now()]);
        if ($counted !== 1) {
            return;
        }

        $version = $scanner->version();
        try {
            $stream = Storage::disk(config('documents.disk'))->readStream($key);
        } catch (UnableToReadFile) {
            // Not chained: the storage error's message names the key (and so the owner's id).
            throw new StoredFileUnreadable;
        }
        // Reached only if the disk is configured not to throw, in which case a failed read returns null.
        if (! is_resource($stream)) {
            throw new StoredFileUnreadable;
        }
        try {
            $result = $scanner->scan($stream);
        } finally {
            fclose($stream);
        }

        $guarded = Document::whereKey($document->id)->where('scan_status', Document::PENDING)
            ->whereNull('deleted_at')->where('storage_key', $key);

        if ($result->isClean()) {
            // One transaction: an uploaded CV file becomes its CV version together with the verdict (D-041).
            DB::transaction(function () use ($guarded, $version, $audit, $document) {
                if ($guarded->update(['scan_status' => Document::CLEAN, 'scanned_at' => now(), 'scanner_version' => $version, 'updated_at' => now()]) === 1) {
                    $audit->record('document.scan_clean', null, $document, metadata: ['document_id' => $document->id]);
                    if ($document->purpose === 'cv') {
                        app(CvUploads::class)->promote($document->fresh());
                    }
                }
            });

            return;
        }

        $changed = $guarded->update([
            'scan_status' => Document::INFECTED, 'storage_key' => null, 'scanned_at' => now(),
            'scanner_version' => $version, 'threat_name' => mb_substr((string) $result->threat, 0, 200), 'updated_at' => now(),
        ]);
        if ($changed === 1) {
            $documents->removeStoredFile($key, $document->id);
            $audit->record('document.infected', null, $document, metadata: ['document_id' => $document->id]);
        }
    }

    /** After the last attempt: failed, never clean (D-038). */
    public function failed(?Throwable $exception): void
    {
        $changed = Document::whereKey($this->documentId)->where('scan_status', Document::PENDING)->whereNull('deleted_at')
            ->update(['scan_status' => Document::FAILED, 'updated_at' => now()]);
        if ($changed === 1) {
            app(AuditLogger::class)->record('document.scan_failed', null, Document::find($this->documentId), metadata: [
                'document_id' => $this->documentId, 'reason' => $exception !== null ? class_basename($exception) : 'unknown',
            ]);
        }
    }
}
