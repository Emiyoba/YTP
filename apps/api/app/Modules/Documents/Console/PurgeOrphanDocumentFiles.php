<?php

namespace App\Modules\Documents\Console;

use App\Modules\Documents\Models\Document;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Removes stored files that no live document points to (D-088 item 9): files
 * left by an interrupted upload or a failed removal after deletion, infection
 * or account deletion. Files younger than an hour are skipped, so an upload in
 * progress is never touched. Logs counts only, never keys or names; a file that
 * could not be removed is logged by its document id and left for the next run.
 */
class PurgeOrphanDocumentFiles extends Command
{
    protected $signature = 'ytp:documents-purge-orphans';

    protected $description = 'Delete stored document files that no live document refers to';

    public function handle(): int
    {
        $disk = Storage::disk(config('documents.disk'));
        $minAge = now()->subMinutes((int) config('documents.orphan_min_age_minutes'))->getTimestamp();
        $removed = 0;
        $kept = 0;
        $failed = 0;

        // A person's files, and from M7.6b an organisation's mentorship library files.
        foreach ([...$disk->allFiles('users'), ...$disk->allFiles('organisations')] as $key) {
            if (! preg_match('#^(users|organisations)/[0-9a-f-]{36}/documents/[0-9a-f-]{36}$#', $key)) {
                $kept++;

                continue;
            }
            if (Document::where('storage_key', $key)->exists() || $disk->lastModified($key) > $minAge) {
                $kept++;

                continue;
            }

            // One file that cannot be removed never stops the rest of the sweep.
            try {
                $deleted = $disk->delete($key) === true;
                $reason = $deleted ? null : 'refused';
            } catch (Throwable $e) {
                $deleted = false;
                $reason = $e::class;
            }
            if ($deleted) {
                $removed++;
            } else {
                $failed++;
                Log::warning('Orphaned document file could not be removed', ['document_id' => basename($key), 'reason' => $reason]);
            }
        }

        $this->info("Removed {$removed} orphaned files; kept {$kept}; could not remove {$failed}.");

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
