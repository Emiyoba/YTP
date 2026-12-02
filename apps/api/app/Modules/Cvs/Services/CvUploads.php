<?php

namespace App\Modules\Cvs\Services;

use App\Models\User;
use App\Modules\Audit\AuditLogger;
use App\Modules\Cvs\Models\Cv;
use App\Modules\Cvs\Models\CvVersion;
use App\Modules\Documents\Models\Document;
use App\Modules\Documents\Services\DocumentService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Uploaded CVs (M2 Stage 7, M2_PLAN §4 and §1f, D-041, D-090, D-094). A PDF or DOCX goes through
 * the Stage 6 lifecycle with `purpose = cv`: the series exists at once, linked to the file being
 * checked, and the scan job creates the version only when the file is clean, in the same
 * transaction as the verdict. Pending, failed and infected files never become versions.
 */
class CvUploads
{
    /** D-090 item 3 (also enforced by the database). */
    public const MAX_UPLOADED_VERSIONS = 10;

    public function __construct(
        private readonly DocumentService $documents,
        private readonly CvService $cvs,
        private readonly AuditLogger $audit,
    ) {}

    /** @param  array{extension: string, mime: string}  $type */
    public function uploadNew(User $user, string $title, UploadedFile $file, array $type): Cv
    {
        $cv = null;
        try {
            $this->documents->upload($user, $file, $type, 'cv', function (Document $document) use ($user, $title, &$cv) {
                // Inside the reservation's transaction, with the owner's row locked.
                $this->assertUploadAllowance($user);
                if (Cv::where('user_id', $user->id)->count() >= Cv::MAX_PER_USER) {
                    throw ValidationException::withMessages(['cv' => 'You can have up to '.Cv::MAX_PER_USER.' CVs. Delete one to add another.']);
                }
                $cv = new Cv;
                $cv->forceFill([
                    'id' => (string) Str::uuid7(), 'user_id' => $user->id, 'title' => $title,
                    'kind' => Cv::UPLOADED, 'pending_document_id' => $document->id,
                ])->save();
                $this->audit->record('cv.created', $user, $cv, metadata: ['cv_id' => $cv->id, 'kind' => Cv::UPLOADED]);
            });
        } catch (RuntimeException $e) {
            // The file could not be stored: its reservation is gone, so remove the empty series too.
            if ($cv !== null && ! CvVersion::where('cv_id', $cv->id)->exists()) {
                Cv::whereKey($cv->id)->whereNull('pending_document_id')->delete();
            }
            throw $e;
        }

        return $cv->fresh();
    }

    /** A new version of an uploaded series: the file is checked, then becomes the next version. */
    public function uploadVersion(User $user, Cv $cv, UploadedFile $file, array $type): Cv
    {
        if ($cv->kind !== Cv::UPLOADED) {
            abort(409, 'This CV is built from your profile. Save a new version instead of uploading a file.');
        }
        $this->documents->upload($user, $file, $type, 'cv', function (Document $document) use ($user, $cv) {
            $locked = Cv::whereKey($cv->id)->lockForUpdate()->firstOrFail();
            $previous = $locked->pending_document_id !== null ? Document::lockForUpdate()->find($locked->pending_document_id) : null;
            if ($previous?->scan_status === Document::PENDING && $previous->deleted_at === null) {
                abort(409, 'The previous file for this CV is still being checked. Try again when the check is complete.');
            }
            $this->assertUploadAllowance($user);
            // A failed or removed earlier upload is replaced: it becomes a tombstone (its file, if any,
            // is left to the orphan sweep: it is no longer referenced).
            if ($previous !== null && $previous->deleted_at === null) {
                $previous->forceFill(['deleted_at' => now(), 'storage_key' => null])->save();
            }
            $locked->forceFill(['pending_document_id' => $document->id])->save();
        });

        return $cv->fresh();
    }

    /** Called by the scan job inside the clean verdict's transaction. */
    public function promote(Document $document): void
    {
        $cv = Cv::where('pending_document_id', $document->id)->lockForUpdate()->first();
        if ($cv === null) {
            // The series was deleted meanwhile: the file is not used anywhere, so it becomes a tombstone.
            Document::whereKey($document->id)->whereNull('deleted_at')->update(['deleted_at' => now(), 'storage_key' => null, 'updated_at' => now()]);

            return;
        }
        $user = User::findOrFail($cv->user_id);
        $content = [
            'schema' => CvSnapshotBuilder::SCHEMA,
            'kind' => Cv::UPLOADED,
            'title' => $cv->title,
            'file' => ['name' => $document->original_name, 'type' => $document->extension, 'size_bytes' => $document->size_bytes],
        ];
        $version = $this->cvs->insertVersion($user, $cv, $content, 'uploaded', $document->id);
        $cv->forceFill(['pending_document_id' => null])->save();
        $this->audit->record('cv.version_saved', null, $cv, metadata: [
            'cv_id' => $cv->id, 'version_number' => $version->version_number, 'source' => 'uploaded', 'content_sha256' => $version->content_sha256,
        ]);
    }

    /** Uploaded versions plus files still being checked stay within D-090's 10. */
    private function assertUploadAllowance(User $user): void
    {
        $versions = CvVersion::where('user_id', $user->id)->where('source', 'uploaded')->count();
        $checking = Cv::where('user_id', $user->id)->whereNotNull('pending_document_id')
            ->whereHas('pendingDocument', fn ($q) => $q->where('scan_status', Document::PENDING)->whereNull('deleted_at'))->count();
        if ($versions + $checking >= self::MAX_UPLOADED_VERSIONS) {
            throw ValidationException::withMessages(['file' => 'You can keep up to '.self::MAX_UPLOADED_VERSIONS.' uploaded CV files. Delete an older version first.']);
        }
    }
}
