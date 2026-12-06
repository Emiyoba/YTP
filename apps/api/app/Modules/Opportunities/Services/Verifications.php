<?php

namespace App\Modules\Opportunities\Services;

use App\Models\User;
use App\Modules\Audit\AuditLogger;
use App\Modules\Documents\Models\Document;
use App\Modules\Documents\Services\DocumentService;
use App\Modules\Documents\Support\FileInspector;
use App\Modules\Opportunities\Models\Organisation;
use App\Modules\Opportunities\Models\OrganisationEvidence;
use App\Modules\Opportunities\Models\OrganisationMember;
use App\Modules\Opportunities\Models\OrganisationVerificationEvent;
use App\Modules\Opportunities\Models\OrganisationVerificationRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;

/**
 * Organisation verification (M3.2, D-102, D-104). Owners upload evidence by kind and submit a request
 * with the representative and a declaration; a reviewer holding `organisations.verify` who is not a
 * member decides. Every status change is written to the append-only history with the actor, time and
 * reason. Every change locks the organisation row, so a submission, a withdrawal and a decision are
 * handled one after the other.
 */
class Verifications
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly DocumentService $documents,
        private readonly OpportunityNotifier $notifier,
    ) {}

    /** Stores an evidence file (scanned before it can be submitted or opened). */
    public function addEvidence(User $owner, Organisation $organisation, UploadedFile $file, string $kind): OrganisationEvidence
    {
        $this->assertEditable($organisation);
        if (! in_array($kind, OrganisationEvidence::allowedKinds($organisation->type), true)) {
            throw ValidationException::withMessages(['kind' => 'Choose a kind of document from the checklist for this type of organisation.']);
        }
        if ((int) $file->getSize() < 1) {
            throw ValidationException::withMessages(['file' => 'The file is empty.']);
        }
        $type = FileInspector::detect($file);
        if ($type === null) {
            throw ValidationException::withMessages(['file' => 'Choose a PDF, JPG or PNG file. The file\'s contents must match its type.']);
        }

        $evidence = null;
        $document = $this->documents->upload($owner, $file, $type, 'organisation_evidence', function (Document $document) use ($owner, $organisation, $kind, &$evidence) {
            $locked = Organisation::whereKey($organisation->id)->lockForUpdate()->firstOrFail();
            $this->assertEditable($locked);
            if (OrganisationEvidence::where('organisation_id', $organisation->id)->count() >= OrganisationEvidence::MAX_PER_ORGANISATION) {
                throw ValidationException::withMessages(['file' => 'An organisation can keep up to '.OrganisationEvidence::MAX_PER_ORGANISATION.' evidence files. Remove one first.']);
            }
            $evidence = OrganisationEvidence::create([
                'organisation_id' => $organisation->id, 'document_id' => $document->id, 'kind' => $kind, 'uploaded_by' => $owner->id,
            ]);
        });
        $this->audit->record('organisation.evidence_added', $owner, $organisation, metadata: [
            'organisation_id' => $organisation->id, 'evidence_id' => $evidence->id, 'document_id' => $document->id, 'kind' => $kind,
        ]);

        return $evidence->setRelation('document', $document->fresh());
    }

    public function removeEvidence(User $owner, Organisation $organisation, string $evidenceId): void
    {
        $documentId = DB::transaction(function () use ($organisation, $evidenceId) {
            $locked = Organisation::whereKey($organisation->id)->lockForUpdate()->firstOrFail();
            $this->assertEditable($locked);
            $evidence = OrganisationEvidence::where('organisation_id', $organisation->id)->whereKey($evidenceId)->firstOrFail();
            $evidence->delete();

            return $evidence->document_id;
        });
        $this->discardDocument($owner, $documentId);
        $this->audit->record('organisation.evidence_removed', $owner, $organisation, metadata: [
            'organisation_id' => $organisation->id, 'evidence_id' => $evidenceId, 'document_id' => $documentId,
        ]);
    }

    /** Submits the organisation for review: every required kind present, every file clean. */
    public function submit(User $owner, Organisation $organisation, string $name, string $position): OrganisationVerificationRequest
    {
        return DB::transaction(function () use ($owner, $organisation, $name, $position) {
            $locked = Organisation::whereKey($organisation->id)->lockForUpdate()->firstOrFail();
            if (! in_array($locked->verification_status, Organisation::CAN_SUBMIT, true)) {
                abort(409, $locked->verification_status === Organisation::PENDING
                    ? 'This organisation is already waiting for review.'
                    : 'This organisation cannot be submitted for verification now.');
            }
            $evidence = OrganisationEvidence::with('document')->where('organisation_id', $locked->id)->orderBy('created_at')->get();
            if ($evidence->contains(fn (OrganisationEvidence $e) => $e->document->scan_status === Document::PENDING && $e->document->deleted_at === null)) {
                throw ValidationException::withMessages(['evidence' => 'Some files are still being checked for security. Submit once the checks are finished.']);
            }
            if ($evidence->contains(fn (OrganisationEvidence $e) => ! $e->document->isUsable())) {
                throw ValidationException::withMessages(['evidence' => 'Remove the files that could not be checked or failed the security check, then submit.']);
            }
            $missing = array_values(array_diff(OrganisationEvidence::REQUIRED[$locked->type] ?? [], $evidence->pluck('kind')->all()));
            if ($missing !== []) {
                throw ValidationException::withMessages(['evidence' => 'Add the missing documents: '
                    .implode('; ', array_map(fn (string $k) => OrganisationEvidence::KINDS[$k], $missing)).'.']);
            }

            $request = OrganisationVerificationRequest::create([
                'organisation_id' => $locked->id,
                'submitted_by' => $owner->id,
                'representative_name' => $name,
                'representative_position' => $position,
                'declaration_version' => OrganisationVerificationRequest::DECLARATION_VERSION,
                'evidence' => $evidence->map(fn (OrganisationEvidence $e) => ['evidence_id' => $e->id, 'document_id' => $e->document_id, 'kind' => $e->kind])->values()->all(),
                'status' => OrganisationVerificationRequest::PENDING,
            ]);
            $this->transition($locked, Organisation::PENDING, $owner, $request, null);
            $this->audit->record('organisation.verification_submitted', $owner, $locked, metadata: [
                'organisation_id' => $locked->id, 'request_id' => $request->id, 'evidence' => $evidence->count(),
            ]);

            return $request;
        });
    }

    /** The owner takes a pending request back; the organisation returns to unverified. */
    public function withdraw(User $owner, Organisation $organisation): void
    {
        DB::transaction(function () use ($owner, $organisation) {
            $locked = Organisation::whereKey($organisation->id)->lockForUpdate()->firstOrFail();
            $request = $this->openRequest($locked->id);
            if ($locked->verification_status !== Organisation::PENDING || $request === null) {
                abort(409, 'There is no request waiting for review.');
            }
            $request->forceFill(['status' => OrganisationVerificationRequest::WITHDRAWN, 'decided_at' => now()])->save();
            $this->transition($locked, Organisation::UNVERIFIED, $owner, $request, 'Withdrawn by the organisation.');
            $this->audit->record('organisation.verification_withdrawn', $owner, $locked, metadata: ['organisation_id' => $locked->id, 'request_id' => $request->id]);
        });
    }

    /**
     * A reviewer's decision on the pending request named by the reviewer (so a decision never lands on
     * a newer submission). Members of the organisation cannot decide (conflict of interest).
     */
    public function decide(User $reviewer, string $organisationId, string $requestId, string $decision, string $reason): Organisation
    {
        return DB::transaction(function () use ($reviewer, $organisationId, $requestId, $decision, $reason) {
            $locked = Organisation::whereKey($organisationId)->lockForUpdate()->first();
            abort_if($locked === null, 404);
            if (OrganisationMember::where('organisation_id', $locked->id)->where('user_id', $reviewer->id)->exists()) {
                abort(403, 'You cannot decide on an organisation you belong to. Ask another reviewer.');
            }
            $request = $this->openRequest($locked->id);
            if ($locked->verification_status !== Organisation::PENDING || $request === null || $request->id !== $requestId) {
                abort(409, 'This request has already been decided, withdrawn or replaced. Reload to see the latest.');
            }

            $request->forceFill(['status' => $decision, 'reviewer_id' => $reviewer->id, 'decision_reason' => $reason, 'decided_at' => now()])->save();
            if ($decision === Organisation::VERIFIED) {
                $locked->forceFill(['verified_at' => now(), 'verification_expires_at' => now()->addMonths(Organisation::VERIFICATION_MONTHS)]);
            } else {
                $locked->forceFill(['verified_at' => null, 'verification_expires_at' => null]);
            }
            $this->transition($locked, $decision, $reviewer, $request, $reason);
            $this->audit->record('organisation.verification_decided', $reviewer, $locked, metadata: [
                'organisation_id' => $locked->id, 'request_id' => $request->id, 'decision' => $decision,
            ]);
            $this->notifier->verificationDecided($locked, $decision, $reason);

            return $locked;
        });
    }

    /** Verified organisations past their expiry date become expired (scheduled daily). */
    public function expireDue(): int
    {
        $count = 0;
        foreach (Organisation::where('verification_status', Organisation::VERIFIED)->where('verification_expires_at', '<=', now())->pluck('id') as $id) {
            $count += DB::transaction(function () use ($id) {
                $locked = Organisation::whereKey($id)->lockForUpdate()->first();
                if ($locked === null || $locked->verification_status !== Organisation::VERIFIED || $locked->verification_expires_at->isFuture()) {
                    return 0;
                }
                $this->transition($locked, Organisation::EXPIRED, null, null, 'The verification is more than '.Organisation::VERIFICATION_MONTHS.' months old.');
                $this->audit->record('organisation.verification_expired', null, $locked, metadata: ['organisation_id' => $locked->id]);

                return 1;
            });
        }

        return $count;
    }

    /**
     * A 5-minute signed link to an evidence file, bound to the viewer's session. A reviewer's opening
     * is recorded (`organisation.evidence_viewed`); an owner's as a download.
     *
     * @return array{url: string, expires_at: string, name: ?string}
     */
    public function evidenceLink(User $viewer, OrganisationEvidence $evidence, bool $asReviewer): array
    {
        $document = $evidence->document;
        if (! $document->isUsable()) {
            abort($document->scan_status === Document::PENDING ? 409 : 404, $document->scan_status === Document::PENDING
                ? 'This file is still being checked for security.'
                : 'This file is not available.');
        }
        $this->audit->record($asReviewer ? 'organisation.evidence_viewed' : 'organisation.evidence_downloaded', $viewer, $evidence->organisation, metadata: [
            'organisation_id' => $evidence->organisation_id, 'evidence_id' => $evidence->id, 'document_id' => $document->id,
        ]);
        $expires = now()->addMinutes((int) config('documents.download_link_minutes'));
        $url = URL::temporarySignedRoute('api.v1.organisation-evidence.content', $expires, ['evidence' => $evidence->id, 'viewer' => $viewer->id]);

        return ['url' => $url, 'expires_at' => $expires->toIso8601ZuluString(), 'name' => $document->original_name];
    }

    /** May this person open the file now? Owners of its organisation, and reviewers. */
    public function canOpen(User $viewer, OrganisationEvidence $evidence): bool
    {
        return $viewer->hasPermission('organisations.verify')
            || OrganisationMember::where('organisation_id', $evidence->organisation_id)->where('user_id', $viewer->id)
                ->where('role', OrganisationMember::OWNER)->exists();
    }

    /** Removes the evidence files of an organisation that has been deleted (after commit). */
    public function discardDocuments(User $actor, iterable $documentIds): void
    {
        foreach ($documentIds as $id) {
            $this->discardDocument($actor, (string) $id);
        }
    }

    public function openRequest(string $organisationId): ?OrganisationVerificationRequest
    {
        return OrganisationVerificationRequest::where('organisation_id', $organisationId)->where('status', OrganisationVerificationRequest::PENDING)->first();
    }

    private function assertEditable(Organisation $organisation): void
    {
        if ($organisation->isLocked()) {
            abort(409, match ($organisation->verification_status) {
                Organisation::PENDING => 'Evidence cannot change while the organisation is waiting for review. Withdraw the request first.',
                default => 'Evidence cannot change while the organisation is verified.',
            });
        }
    }

    /** Changes the status (saving any other pending changes on the row) and records the event. */
    private function transition(Organisation $organisation, string $to, ?User $actor, ?OrganisationVerificationRequest $request, ?string $reason): void
    {
        $from = $organisation->verification_status;
        $organisation->verification_status = $to;
        $organisation->save();
        OrganisationVerificationEvent::create([
            'organisation_id' => $organisation->id, 'request_id' => $request?->id, 'from_status' => $from, 'to_status' => $to,
            'actor_id' => $actor?->id, 'reason' => $reason,
        ]);
    }

    private function discardDocument(User $actor, string $documentId): void
    {
        $document = Document::whereKey($documentId)->whereNull('deleted_at')->first();
        if ($document !== null && $document->purpose === 'organisation_evidence') {
            $this->documents->delete($actor, $document);
        }
    }
}
