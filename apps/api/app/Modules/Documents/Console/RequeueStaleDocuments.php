<?php

namespace App\Modules\Documents\Console;

use App\Modules\Audit\AuditLogger;
use App\Modules\Documents\Jobs\ScanDocument;
use App\Modules\Documents\Models\Document;
use Illuminate\Console\Command;

/**
 * Keeps scans moving (D-088 item 4): re-queues documents left pending (for
 * example after a lost job) and marks documents never scanned within 24 hours
 * as failed. Never marks anything clean. Logs counts only.
 */
class RequeueStaleDocuments extends Command
{
    protected $signature = 'ytp:documents-requeue-stale';

    protected $description = 'Re-queue stalled document scans; mark documents pending for over 24 hours as failed';

    public function handle(AuditLogger $audit): int
    {
        $failBefore = now()->subHours((int) config('documents.fail_pending_after_hours'));
        $failed = 0;
        foreach (Document::where('scan_status', Document::PENDING)->whereNull('deleted_at')->where('created_at', '<', $failBefore)->pluck('id') as $id) {
            $changed = Document::whereKey($id)->where('scan_status', Document::PENDING)->whereNull('deleted_at')
                ->update(['scan_status' => Document::FAILED, 'updated_at' => now()]);
            if ($changed === 1) {
                $failed++;
                $audit->record('document.scan_failed', null, Document::find($id), metadata: ['document_id' => $id, 'reason' => 'pending_too_long']);
            }
        }

        $requeued = 0;
        $stalledBefore = now()->subMinutes((int) config('documents.requeue_after_minutes'));
        foreach (Document::where('scan_status', Document::PENDING)->whereNull('deleted_at')->whereNotNull('storage_key')
            ->where('updated_at', '<', $stalledBefore)->pluck('id') as $id) {
            ScanDocument::dispatch($id); // unique per document: a job already queued is not duplicated
            $requeued++;
        }

        $this->info("Re-queued {$requeued}; marked failed {$failed}.");

        return self::SUCCESS;
    }
}
