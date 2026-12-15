<?php

namespace App\Modules\Documents\Services;

use App\Models\User;
use App\Modules\Audit\AuditLogger;
use App\Modules\Documents\Jobs\ScanDocument;
use App\Modules\Documents\Models\Document;
use App\Modules\Documents\Support\FileInspector;
use App\Modules\Opportunities\Models\Organisation;
use App\Modules\Opportunities\Services\Applications;
use Closure;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * The owner-facing document lifecycle (M2_PLAN §1e, D-038, D-039, D-088).
 * Short transactions only; no database lock is ever held during storage or
 * scanner network calls.
 */
class DocumentService
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly EvidenceLinks $evidence,
    ) {}

    /**
     * Upload: checks, quota reserved under the owner's lock, then the file is stored,
     * then the scan is queued. Nothing over quota ever reaches storage.
     *
     * @param  array{extension: string, mime: string}  $type  from FileInspector::detect()
     * @param  string  $purpose  `evidence` (the Documents tab) or `cv` (an uploaded CV, Stage 7)
     * @param  (Closure(Document): void)|null  $withReservation  runs inside the reservation's transaction
     *                                                           (for example to link a CV to the file before its scan is queued)
     */
    public function upload(User $user, UploadedFile $file, array $type, string $purpose = 'evidence', ?Closure $withReservation = null): Document
    {
        $size = (int) $file->getSize();
        $path = (string) $file->getRealPath();
        $id = (string) Str::uuid7();
        $key = "users/{$user->id}/documents/{$id}";
        // Hashed before the transaction, so the owner's row is locked only for the quota check and insert.
        $sha256 = hash_file('sha256', $path);

        $document = DB::transaction(function () use ($user, $file, $type, $size, $sha256, $id, $key, $purpose, $withReservation) {
            // Serialise this owner's uploads, quota checks and account deletion.
            User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            $used = (int) Document::where('user_id', $user->id)->whereNull('deleted_at')
                ->whereIn('scan_status', [Document::PENDING, Document::CLEAN, Document::FAILED])
                ->sum('size_bytes');
            if ($used + $size > (int) config('documents.quota_bytes')) {
                throw ValidationException::withMessages([
                    'file' => 'This file would take you over your 50 MB of document storage. Delete a document to make room.',
                ]);
            }

            $document = new Document;
            $document->forceFill([
                'id' => $id,
                'user_id' => $user->id,
                'purpose' => $purpose,
                'original_name' => FileInspector::cleanName((string) $file->getClientOriginalName(), $type['extension']),
                'extension' => $type['extension'],
                'mime_type' => $type['mime'],
                'size_bytes' => $size,
                'sha256' => $sha256,
                'storage_key' => $key,
                'scan_status' => Document::PENDING,
            ])->save();
            if ($withReservation !== null) {
                $withReservation($document);
            }

            return $document;
        });

        return $this->storeAndScan($user, $document, $path, $key, $size, $type['mime']);
    }

    /**
     * M7.6b (N2, N4): an upload owned by an organisation, for its mentorship library. The organisation's own
     * quota (200 MB, a setting) is checked under the organisation's lock; the uploader is recorded. Organisation
     * files survive the uploader's account deletion.
     *
     * @param  array{extension: string, mime: string}  $type  from FileInspector::detect()
     */
    public function uploadForOrganisation(Organisation $organisation, User $uploader, UploadedFile $file, array $type, string $purpose = 'mentorship'): Document
    {
        $size = (int) $file->getSize();
        $path = (string) $file->getRealPath();
        $id = (string) Str::uuid7();
        $key = "organisations/{$organisation->id}/documents/{$id}";
        $sha256 = hash_file('sha256', $path);

        $document = DB::transaction(function () use ($organisation, $uploader, $file, $type, $size, $sha256, $id, $key, $purpose) {
            // Serialise this organisation's uploads, quota checks and deletion.
            Organisation::whereKey($organisation->id)->lockForUpdate()->firstOrFail();
            if ($this->organisationUsed($organisation->id) + $size > (int) config('documents.organisation_quota_bytes')) {
                throw ValidationException::withMessages([
                    'file' => 'This file would take the organisation over its 200 MB of library storage. Delete or replace a file to make room.',
                ]);
            }

            $document = new Document;
            $document->forceFill([
                'id' => $id,
                'user_id' => null,
                'organisation_id' => $organisation->id,
                'uploaded_by' => $uploader->id,
                'purpose' => $purpose, // `mentorship` (M7.6b) or `learning` (M8.3)
                'original_name' => FileInspector::cleanName((string) $file->getClientOriginalName(), $type['extension']),
                'extension' => $type['extension'],
                'mime_type' => $type['mime'],
                'size_bytes' => $size,
                'sha256' => $sha256,
                'storage_key' => $key,
                'scan_status' => Document::PENDING,
            ])->save();

            return $document;
        });

        return $this->storeAndScan($uploader, $document, $path, $key, $size, $type['mime']);
    }

    /** @return array{used_bytes: int, limit_bytes: int} */
    public function organisationQuota(string $organisationId): array
    {
        return ['used_bytes' => $this->organisationUsed($organisationId), 'limit_bytes' => (int) config('documents.organisation_quota_bytes')];
    }

    /**
     * Before an organisation is deleted (M7.6b): its own documents become tombstones without a name or hash,
     * so the RESTRICT foreign key lets the organisation go. Returns the storage keys to remove after commit.
     *
     * @return array<string, string> document id => storage key
     */
    public function tombstoneForOrganisation(string $organisationId): array
    {
        $rows = Document::where('organisation_id', $organisationId)->lockForUpdate()->get(['id', 'storage_key']);
        if ($rows->isNotEmpty()) {
            Document::where('organisation_id', $organisationId)->update([
                'organisation_id' => null, 'original_name' => null, 'sha256' => null, 'storage_key' => null,
                'deleted_at' => DB::raw('COALESCE(deleted_at, NOW())'), 'updated_at' => now(),
            ]);
        }

        return $rows->pluck('storage_key', 'id')->filter()->all();
    }

    private function organisationUsed(string $organisationId): int
    {
        return (int) Document::where('organisation_id', $organisationId)->whereNull('deleted_at')
            ->whereIn('scan_status', [Document::PENDING, Document::CLEAN, Document::FAILED])->sum('size_bytes');
    }

    /** Stores the reserved file, then queues its scan. Nothing over quota ever reaches this point. */
    private function storeAndScan(User $user, Document $document, string $path, string $key, int $size, string $mime): Document
    {
        $id = $document->id;
        try {
            $stream = fopen($path, 'rb');
            $stored = Storage::disk(config('documents.disk'))->writeStream($key, $stream, ['ContentType' => 'application/octet-stream']);
            if (is_resource($stream)) {
                fclose($stream);
            }
            if ($stored === false) {
                throw new \RuntimeException('The storage write was refused.');
            }
        } catch (Throwable $e) {
            // The reservation is removed; nothing usable or scannable remains. A partly written
            // file, if any, is removed by the orphan sweep.
            Document::whereKey($id)->where('scan_status', Document::PENDING)->where('scan_attempts', 0)->delete();
            Log::warning('Document storage write failed', ['document_id' => $id, 'exception' => $e::class]);

            throw new \RuntimeException('The document could not be stored.', previous: $e);
        }

        // The file is stored: from here on the upload has succeeded. A failure to queue the scan or
        // to audit is reported, never shown to the owner as a failed upload. The document stays
        // pending (never usable) and the requeue sweep queues any scan that was not queued here.
        try {
            ScanDocument::dispatch($id);
        } catch (Throwable $e) {
            report($e);
        }
        try {
            $this->audit->record('document.uploaded', $user, $document, metadata: array_filter([
                'document_id' => $id, 'size_bytes' => $size, 'mime_type' => $mime, 'organisation_id' => $document->organisation_id,
            ], fn ($v) => $v !== null));
        } catch (Throwable $e) {
            report($e);
        }

        return $document;
    }

    /** The owner's live evidence document (404 otherwise). CV files are managed under My CVs only. */
    public function findOwned(User $user, string $id): Document
    {
        return Document::where('user_id', $user->id)->where('purpose', 'evidence')->whereNull('deleted_at')->whereKey($id)->firstOrFail();
    }

    /**
     * A 5-minute signed link that also needs the owner's session (D-088 item 5).
     *
     * @return array{url: string, expires_at: string}
     */
    public function issueDownload(User $user, Document $document): array
    {
        $expires = now()->addMinutes((int) config('documents.download_link_minutes'));
        $url = URL::temporarySignedRoute('api.v1.documents.content', $expires, ['document' => $document->id]);
        $this->audit->record('document.download_issued', $user, $document, metadata: ['document_id' => $document->id]);

        return ['url' => $url, 'expires_at' => $expires->toIso8601ZuluString()];
    }

    /**
     * Streams a usable document as an attachment with the locked-down headers (M2 Stage 6). The caller has
     * already checked that the signed-in person may read it (the owner here; M7.6a mentorship files too).
     */
    public function contentResponse(Document $model, bool $inline = false): StreamedResponse
    {
        $stream = Storage::disk(config('documents.disk'))->readStream((string) $model->storage_key);
        abort_unless(is_resource($stream), 404);

        $name = (string) $model->original_name;
        $fallback = 'document.'.$model->extension;

        return response()->stream(function () use ($stream) {
            fpassthru($stream);
            fclose($stream);
        }, 200, [
            'Content-Type' => $model->mime_type,
            'Content-Length' => (string) $model->size_bytes,
            'Content-Disposition' => HeaderUtils::makeDisposition($inline ? HeaderUtils::DISPOSITION_INLINE : HeaderUtils::DISPOSITION_ATTACHMENT, $name, $fallback),
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "sandbox; default-src 'none'",
            'Cache-Control' => 'no-store, private',
            'Cross-Origin-Resource-Policy' => 'same-origin',
            'Referrer-Policy' => 'no-referrer',
        ]);
    }

    /** Delete: tombstone kept (D-039), stored file removed after commit. */
    public function delete(User $user, Document $document): void
    {
        $key = DB::transaction(function () use ($document) {
            $locked = Document::whereKey($document->id)->whereNull('deleted_at')->lockForUpdate()->firstOrFail();
            $this->assertNotInUse($locked);
            $key = $locked->storage_key;
            $locked->forceFill(['deleted_at' => now(), 'storage_key' => null])->save();

            return $key;
        });

        if ($key !== null) {
            $this->removeStoredFile($key, $document->id);
        }
        $this->audit->record('document.deleted', $user, $document, metadata: ['document_id' => $document->id]);
    }

    /** A failed document may be checked again (at most three times a day). */
    public function retry(User $user, Document $document): void
    {
        $changed = Document::whereKey($document->id)->where('scan_status', Document::FAILED)
            ->whereNull('deleted_at')->whereNotNull('storage_key')
            ->update(['scan_status' => Document::PENDING, 'scan_attempts' => 0, 'updated_at' => now()]);
        if ($changed !== 1) {
            abort(409, 'Only a document that could not be checked can be checked again.');
        }

        ScanDocument::dispatch($document->id);
        $this->audit->record('document.retry_requested', $user, $document, metadata: ['document_id' => $document->id]);
    }

    /** @return array{used_bytes: int, limit_bytes: int} */
    public function quota(User $user): array
    {
        return [
            'used_bytes' => (int) Document::where('user_id', $user->id)->whereNull('deleted_at')
                ->whereIn('scan_status', [Document::PENDING, Document::CLEAN, Document::FAILED])->sum('size_bytes'),
            'limit_bytes' => (int) config('documents.quota_bytes'),
        ];
    }

    /**
     * A document attached as evidence cannot be deleted (D-039): 409 with where it
     * is used, so the owner can detach it first. Called with the document row
     * locked; attaching takes the same lock, so a concurrent attach cannot slip in.
     */
    protected function assertNotInUse(Document $document): void
    {
        $usage = $this->evidence->usage($document);
        if ($usage !== []) {
            throw new HttpResponseException(response()->json([
                'message' => 'This document is attached to your profile. Remove it from these records first.',
                'used_in' => $usage,
            ], 409));
        }
        // M3.5: a document sent with an application stays with it (also a database guard).
        if (Applications::documentInUse($document->id)) {
            throw new HttpResponseException(response()->json([
                'message' => 'This document was sent with an application and is kept with it. You can delete it once you have withdrawn and deleted that application, or once the application is anonymised.',
            ], 409));
        }
    }

    public function removeStoredFile(string $key, string $documentId): void
    {
        // A refusal or an error leaves the file to the orphan sweep; never fatal to the owner's action.
        // Logged by document id and reason only: never the storage key or the exception message.
        try {
            $reason = Storage::disk(config('documents.disk'))->delete($key) === true ? null : 'refused';
        } catch (Throwable $e) {
            $reason = $e::class;
        }
        if ($reason !== null) {
            Log::warning('Stored document file could not be removed', ['document_id' => $documentId, 'reason' => $reason]);
        }
    }
}
