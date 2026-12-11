<?php

namespace App\Modules\Opportunities\Services;

use App\Models\User;
use App\Modules\Audit\AuditLogger;
use App\Modules\Documents\Models\Document;
use App\Modules\Documents\Services\DocumentService;
use App\Modules\Documents\Support\FileInspector;
use App\Modules\Mentorship\Models\MentorshipMaterial;
use App\Modules\Mentorship\Models\MentorshipModule;
use App\Modules\Mentorship\Services\Programmes;
use App\Modules\Opportunities\Models\Organisation;
use App\Modules\Opportunities\Models\OrganisationEvidence;
use App\Modules\Opportunities\Models\OrganisationMember;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Employer organisations (M3.1, D-102). Access rule used everywhere: someone who is not a member
 * gets 404 (an organisation's existence is not revealed); a recruiter asking for an owner action
 * gets 403. Audit entries carry ids and field names only.
 */
class Organisations
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly DocumentService $documents,
    ) {}

    /** The caller's membership, or 404. */
    public function membership(User $user, string $organisationId): OrganisationMember
    {
        $member = OrganisationMember::with('organisation')->where('organisation_id', $organisationId)->where('user_id', $user->id)->first();
        abort_if($member === null, 404);

        return $member;
    }

    /** The caller's membership as an owner: 404 for non-members, 403 for recruiters. */
    public function ownership(User $user, string $organisationId): OrganisationMember
    {
        $member = $this->membership($user, $organisationId);
        abort_unless($member->isOwner(), 403, 'Only an owner of this organisation can do this.');

        return $member;
    }

    /** @param array<string, mixed> $data */
    public function create(User $user, array $data): Organisation
    {
        return DB::transaction(function () use ($user, $data) {
            User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            if (OrganisationMember::where('user_id', $user->id)->count() >= Organisation::MAX_PER_USER) {
                throw ValidationException::withMessages(['limit' => 'You can belong to at most '.Organisation::MAX_PER_USER.' organisations.']);
            }
            $organisation = new Organisation($data);
            $organisation->created_by = $user->id;
            $organisation->save();
            OrganisationMember::create(['organisation_id' => $organisation->id, 'user_id' => $user->id, 'role' => OrganisationMember::OWNER, 'joined_at' => now()]);
            $this->audit->record('organisation.created', $user, $organisation, metadata: ['organisation_id' => $organisation->id, 'type' => $organisation->type]);

            return $organisation;
        });
    }

    /** @param array<string, mixed> $data */
    public function update(User $user, Organisation $organisation, array $data): Organisation
    {
        return DB::transaction(function () use ($user, $organisation, $data) {
            // Under review, verified or suspended: the name and type that were checked stay fixed (M3.2, D-104).
            $locked = Organisation::whereKey($organisation->id)->lockForUpdate()->firstOrFail();
            $locked->fill($data);
            if ($locked->isLocked() && ($locked->isDirty('name') || $locked->isDirty('type'))) {
                throw ValidationException::withMessages([$locked->isDirty('name') ? 'name' : 'type' => $locked->verification_status === Organisation::PENDING
                    ? 'The name and type cannot change while the organisation is waiting for review. Withdraw the request first.'
                    : 'The name and type of a verified organisation cannot change. Contact the YTP team if they are wrong.']);
            }
            $changed = array_keys($locked->getDirty());
            if ($changed !== []) {
                $locked->save();
                $this->audit->record('organisation.updated', $user, $locked, metadata: ['organisation_id' => $locked->id, 'fields' => $changed]);
            }

            return $locked;
        });
    }

    /** Stores a new logo (scanned before it is shown) and removes the previous one. */
    public function setLogo(User $user, Organisation $organisation, UploadedFile $file): Organisation
    {
        $type = FileInspector::detect($file, 'logo_types');
        if ($type === null) {
            throw ValidationException::withMessages(['file' => 'Choose a PNG or JPG image. The file\'s contents must match its type.']);
        }
        $document = $this->documents->upload($user, $file, $type, 'organisation_logo');
        $previous = DB::transaction(function () use ($organisation, $document) {
            $locked = Organisation::whereKey($organisation->id)->lockForUpdate()->firstOrFail();
            $previous = $locked->logo_document_id;
            $locked->forceFill(['logo_document_id' => $document->id])->save();

            return $previous;
        });
        $this->discardLogo($user, $previous);
        $this->audit->record('organisation.logo_changed', $user, $organisation, metadata: ['organisation_id' => $organisation->id, 'document_id' => $document->id]);

        return $organisation->fresh();
    }

    public function removeLogo(User $user, Organisation $organisation): void
    {
        $previous = DB::transaction(function () use ($organisation) {
            $locked = Organisation::whereKey($organisation->id)->lockForUpdate()->firstOrFail();
            $previous = $locked->logo_document_id;
            $locked->forceFill(['logo_document_id' => null])->save();

            return $previous;
        });
        if ($previous !== null) {
            $this->discardLogo($user, $previous);
            $this->audit->record('organisation.logo_removed', $user, $organisation, metadata: ['organisation_id' => $organisation->id]);
        }
    }

    /** Deletes the organisation (owners only; confirmed by its exact name). Members and invitations go with it. */
    public function delete(User $user, Organisation $organisation): void
    {
        $logo = $organisation->logo_document_id;
        [$evidence, $libraryFiles] = DB::transaction(function () use ($user, $organisation) {
            Organisation::whereKey($organisation->id)->lockForUpdate()->firstOrFail();
            $evidence = OrganisationEvidence::where('organisation_id', $organisation->id)->pluck('document_id')->all();
            $this->audit->record('organisation.deleted', $user, null, metadata: ['organisation_id' => $organisation->id, 'members' => $organisation->members()->count()]);
            // M7.6b: the organisation's own mentorship library files become tombstones; its materials and
            // modules go with it (cascade).
            $libraryFiles = app(DocumentService::class)->tombstoneForOrganisation($organisation->id);
            // M7.7a (§4.4): open programme mentorships end first (`programme_closed`); both people keep them.
            app(Programmes::class)->closeForOrganisation($organisation->id, $user);
            // Modules before library items, so no module item is left pointing at a removed item mid-cascade.
            MentorshipModule::where('owner_organisation_id', $organisation->id)->delete();
            MentorshipMaterial::where('owner_organisation_id', $organisation->id)->delete();
            Organisation::whereKey($organisation->id)->delete();

            return [$evidence, $libraryFiles];
        });
        $this->discardLogo($user, $logo);
        app(Verifications::class)->discardDocuments($user, $evidence);
        foreach ($libraryFiles as $documentId => $key) {
            app(DocumentService::class)->removeStoredFile($key, (string) $documentId);
        }
    }

    /** The logo file shown publicly: only a clean organisation logo. */
    public function logoFile(string $organisationId): ?Document
    {
        $organisation = Organisation::with('logo')->find($organisationId);
        $logo = $organisation?->logo;

        return $logo !== null && $logo->purpose === 'organisation_logo' && $logo->isUsable() ? $logo : null;
    }

    private function discardLogo(User $user, ?string $documentId): void
    {
        $document = $documentId ? Document::whereKey($documentId)->whereNull('deleted_at')->first() : null;
        if ($document !== null && $document->purpose === 'organisation_logo') {
            $this->documents->delete($user, $document);
        }
    }
}
