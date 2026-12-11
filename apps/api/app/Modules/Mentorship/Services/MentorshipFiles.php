<?php

namespace App\Modules\Mentorship\Services;

use App\Models\User;
use App\Modules\Audit\AuditLogger;
use App\Modules\Documents\Models\Document;
use App\Modules\Documents\Services\DocumentService;
use App\Modules\Documents\Support\FileInspector;
use App\Modules\Mentorship\Models\Mentorship;
use App\Modules\Mentorship\Models\MentorshipMaterial as Material;
use App\Modules\Mentorship\Models\MentorshipMaterialShare as Share;
use App\Modules\Mentorship\Models\MentorshipMaterialVersion as Version;
use App\Modules\Mentorship\Models\MentorshipMilestone as Milestone;
use App\Modules\Mentorship\Models\MentorshipMilestoneEvidence as Evidence;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Files in mentorships (M7.6a, M7_6_PLAN §4.2, D-170). Library files and milestone evidence are `mentorship`
 * documents, uploaded through the M2 document service: the same type checks, the 50 MB quota (N4), malware
 * scanning and tombstones. A file is only ever read through a 5-minute signed link that also needs the
 * reader's session; who may read it is checked again on every request (§4.6), and each link is audited.
 */
class MentorshipFiles
{
    public function __construct(private readonly DocumentService $documents, private readonly AuditLogger $audit) {}

    /** Uploads one PDF, JPG or PNG of at most 5 MB as the user's `mentorship` document. */
    public function upload(User $user, UploadedFile $file): Document
    {
        if ((int) $file->getSize() < 1) {
            throw ValidationException::withMessages(['file' => 'The file is empty.']);
        }
        if ((int) $file->getSize() > (int) config('documents.max_file_bytes')) {
            throw ValidationException::withMessages(['file' => 'The file must be 5 MB or smaller.']);
        }
        $type = FileInspector::detect($file);
        if ($type === null) {
            throw ValidationException::withMessages(['file' => 'Choose a PDF, JPG or PNG file. The file\'s contents must match its type.']);
        }
        try {
            return $this->documents->upload($user, $file, $type, 'mentorship');
        } catch (ValidationException $e) {
            throw $e;
        } catch (Throwable $e) {
            report($e);
            abort(503, 'The file could not be stored. Please try again.');
        }
    }

    /** A file the upload created but that could not be used: turned into a tombstone, freeing the quota. */
    public function discard(User $user, Document $document): void
    {
        try {
            $this->documents->delete($user, $document);
        } catch (Throwable $e) {
            report($e);
        }
    }

    /** @return array{url: string, expires_at: string} */
    public function link(User $user, Document $document, string $why): array
    {
        if (! $document->isUsable()) {
            abort($document->scan_status === Document::INFECTED ? 404 : 409, match ($document->scan_status) {
                Document::PENDING => 'This file is still being checked for security.',
                Document::FAILED => 'This file could not be checked, so it cannot be opened.',
                default => 'This file is no longer available.',
            });
        }
        $expires = now()->addMinutes((int) config('documents.download_link_minutes'));
        $url = URL::temporarySignedRoute('api.v1.mentorship.files.content', $expires, ['document' => $document->id]);
        $this->audit->record('mentorship.file.link_issued', $user, $document, metadata: ['document_id' => $document->id, 'why' => $why]);

        return ['url' => $url, 'expires_at' => $expires->toIso8601ZuluString()];
    }

    /** May this person read this mentorship file right now? */
    public function mayRead(User $user, Document $document): bool
    {
        if ($document->purpose !== 'mentorship' || ! $document->isUsable()) {
            return false;
        }
        if ($document->user_id === $user->id) {
            return true;
        }
        // The current version of a library item shared into an open mentorship where the reader is the mentee.
        $version = Version::where('document_id', $document->id)->first();
        if ($version !== null) {
            $material = Material::find($version->material_id);

            return $material !== null && $material->version === $version->version
                && Share::where('material_id', $material->id)->whereNull('withdrawn_at')
                    ->whereIn('mentorship_id', Mentorship::where('mentee_id', $user->id)->whereIn('status', Mentorship::OPEN)->select('id'))
                    ->exists();
        }
        // Open evidence on a milestone of a mentorship the reader takes part in.
        $evidence = Evidence::where('document_id', $document->id)->whereNull('removed_at')->first();
        if ($evidence !== null) {
            $mentorship = Mentorship::whereKey(Milestone::whereKey($evidence->milestone_id)->value('mentorship_id'))
                ->where(fn ($q) => $q->where('mentor_id', $user->id)->orWhere('mentee_id', $user->id))->first();

            return $mentorship !== null && MilestoneEvidence::mayOpen($evidence, $mentorship, $user->id);
        }

        return false;
    }

    /** `https` only, with a host, without credentials; at most 500 characters. */
    public static function checkedLink(string $value, string $field): string
    {
        $url = trim($value);
        $parts = parse_url($url);
        if (mb_strlen($url) > 500 || $parts === false || ($parts['scheme'] ?? '') !== 'https' || empty($parts['host'])
            || isset($parts['user']) || isset($parts['pass']) || ! filter_var($url, FILTER_VALIDATE_URL)) {
            throw ValidationException::withMessages([$field => 'Give a full link starting with https://.']);
        }

        return $url;
    }
}
