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
use App\Modules\Mentorship\Models\MentorshipModuleAssignment;
use App\Modules\Mentorship\Models\MentorshipModuleItem;
use App\Modules\Opportunities\Models\Organisation;
use Closure;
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
        return $this->store($file, fn (array $type) => $this->documents->upload($user, $file, $type, 'mentorship'));
    }

    /** M7.6b (N2, N4): the same, owned by an organisation, within its 200 MB library quota. */
    public function uploadForOrganisation(Organisation $organisation, User $uploader, UploadedFile $file): Document
    {
        return $this->store($file, fn (array $type) => $this->documents->uploadForOrganisation($organisation, $uploader, $file, $type));
    }

    /**
     * The shared checks (empty, 5 MB, PDF/JPG/PNG by content) before `$upload` stores the file. Also used by
     * learning course files (M8.3).
     *
     * @param  Closure(array{extension: string, mime: string}): Document  $upload
     */
    public function checked(UploadedFile $file, Closure $upload): Document
    {
        return $this->store($file, $upload);
    }

    /** @param Closure(array{extension: string, mime: string}): Document $upload */
    private function store(UploadedFile $file, Closure $upload): Document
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
            return $upload($type);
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
        if ($document->user_id !== null && $document->user_id === $user->id) {
            return true;
        }
        $version = Version::where('document_id', $document->id)->first();
        if ($version !== null) {
            $material = Material::find($version->material_id);
            if ($material === null) {
                return false;
            }
            // M7.6b: an organisation's files are read by its content managers (any version) and, for the
            // current version of an active item, by mentors holding an active affiliation with it (N9).
            if ($material->owner_organisation_id !== null) {
                if (app(OrganisationLibrary::class)->isContentManager($user, $material->owner_organisation_id)) {
                    return true;
                }
                if ($material->version === $version->version && $material->status === Material::ACTIVE
                    && Library::affiliatedOrganisations($user->id)->where('organisation_id', $material->owner_organisation_id)->exists()) {
                    return true;
                }
            }
            if ($material->version !== $version->version) {
                return false;
            }
            $menteeOf = Mentorship::where('mentee_id', $user->id)->whereIn('status', Mentorship::OPEN)->select('id');

            // The current version of an item shared into an open mentorship where the reader is the mentee, or
            // used by a resource item of a module assigned to them (M7.6b: for as long as the assignment lasts).
            return Share::where('material_id', $material->id)->whereNull('withdrawn_at')->whereIn('mentorship_id', $menteeOf)->exists()
                || MentorshipModuleItem::where('material_id', $material->id)->whereNull('archived_at')
                    ->whereIn('module_id', MentorshipModuleAssignment::whereNull('withdrawn_at')->whereIn('mentorship_id', $menteeOf)->select('module_id'))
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
