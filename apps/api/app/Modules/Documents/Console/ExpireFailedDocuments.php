<?php

namespace App\Modules\Documents\Console;

use App\Modules\Audit\AuditLogger;
use App\Modules\Documents\Models\Document;
use App\Modules\Documents\Services\DocumentService;
use Illuminate\Console\Command;

/**
 * Documents that stayed failed for 30 days lose their stored file; the
 * tombstone is kept (D-088 item 7, D-039). Logs counts only.
 */
class ExpireFailedDocuments extends Command
{
    protected $signature = 'ytp:documents-expire-failed';

    protected $description = 'Remove the stored files of documents failed for more than 30 days (tombstones kept)';

    public function handle(AuditLogger $audit, DocumentService $documents): int
    {
        $before = now()->subDays((int) config('documents.expire_failed_after_days'));
        $expired = 0;

        foreach (Document::where('scan_status', Document::FAILED)->whereNull('deleted_at')->whereNotNull('storage_key')
            ->where('updated_at', '<', $before)->get(['id', 'storage_key']) as $row) {
            $changed = Document::whereKey($row->id)->where('scan_status', Document::FAILED)->whereNull('deleted_at')
                ->where('storage_key', $row->storage_key)->where('updated_at', '<', $before)->update(['deleted_at' => now(), 'storage_key' => null, 'updated_at' => now()]);
            if ($changed === 1) {
                $documents->removeStoredFile((string) $row->storage_key, $row->id);
                $audit->record('document.expired', null, Document::find($row->id), metadata: ['document_id' => $row->id, 'reason' => 'failed_30_days']);
                $expired++;
            }
        }

        $this->info("Expired {$expired} failed documents.");

        return self::SUCCESS;
    }
}
