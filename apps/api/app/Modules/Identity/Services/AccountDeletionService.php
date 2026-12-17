<?php

namespace App\Modules\Identity\Services;

use App\Models\User;
use App\Modules\Audit\AuditLogger;
use App\Modules\Cvs\Models\Cv;
use App\Modules\Documents\Models\Document;
use App\Modules\Documents\Models\TalentEvidence;
use App\Modules\Documents\Services\DocumentService;
use App\Modules\Learning\Models\LearningCourse;
use App\Modules\Learning\Models\LearningProvider;
use App\Modules\Mentorship\Models\MentorshipMaterial;
use App\Modules\Mentorship\Models\MentorshipModule;
use App\Modules\Mentorship\Services\Mentorships;
use App\Modules\Mentorship\Services\Programmes;
use App\Modules\Mentorship\Services\ProgrammeSessions;
use App\Modules\Opportunities\Models\Application;
use App\Modules\Opportunities\Models\Organisation;
use App\Modules\Opportunities\Models\OrganisationEvidence;
use App\Modules\Opportunities\Models\OrganisationMember;
use App\Modules\Talent\Moderation\Models\ModerationAppeal;
use App\Modules\Talent\Moderation\Models\ModerationException;
use App\Modules\Talent\Moderation\Models\ModerationIdentityAccess;
use Illuminate\Support\Facades\DB;

/**
 * The ONLY way to delete a user account (D-078, D-080). In one transaction:
 *
 *  1. anonymise the user's moderation appeals (user link, entry link and
 *     message removed; decisions, reasons, wording snapshot and timestamps
 *     kept as the minimum moderation history);
 *  2. end their active exceptions (`account_deleted`);
 *  3. mark delayed identity notices on their appeals `not_deliverable`;
 *  4. delete their CVs and saved versions (D-094), remove their evidence links
 *     and turn their documents into tombstones without personal data (D-088);
 *  5. audit everything through AuditLogger (ids only);
 *  6. authorise exactly one deletion with the transaction-local marker,
 *     delete the user (profile rows cascade), and clear the marker at once;
 *  7. after commit, remove the documents' stored files.
 *
 * Never deletes moderation records, audit entries or catalogue rows. The
 * database guard refuses any other deletion of users (an accidental-bypass
 * guard, not a security boundary: D-078).
 */
class AccountDeletionService
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly DocumentService $documents,
    ) {}

    public function delete(User $user, ?User $actor = null): void
    {
        $storageKeys = DB::transaction(function () use ($user, $actor) {
            $userId = $user->getKey();
            $now = now();

            // Serialise with this user's uploads (which lock the same row) so no document
            // reservation can appear after the tombstones below are written.
            User::whereKey($userId)->lockForUpdate()->first();

            // Organisations (M3.1): an organisation keeps an owner. Where this person is the only
            // owner, the longest-standing other member becomes owner; with nobody else, the
            // organisation goes with the account. Their other memberships go by cascade.
            $organisationsDeleted = 0;
            $orphanEvidence = [];
            $organisationFiles = [];
            foreach (OrganisationMember::where('user_id', $userId)->where('role', OrganisationMember::OWNER)->pluck('organisation_id') as $organisationId) {
                Organisation::whereKey($organisationId)->lockForUpdate()->first();
                if (OrganisationMember::where('organisation_id', $organisationId)->where('role', OrganisationMember::OWNER)->where('user_id', '<>', $userId)->exists()) {
                    continue;
                }
                $successor = OrganisationMember::where('organisation_id', $organisationId)->where('user_id', '<>', $userId)->orderBy('joined_at')->orderBy('id')->first();
                if ($successor !== null) {
                    $successor->forceFill(['role' => OrganisationMember::OWNER])->save();
                    $this->audit->record('organisation.ownership_transferred', $actor, null, metadata: [
                        'organisation_id' => $organisationId, 'member_id' => $successor->id, 'cause' => 'account_deleted',
                    ]);
                } else {
                    // Evidence files uploaded by former members go with the organisation (M3.2).
                    $orphanEvidence = array_merge($orphanEvidence, OrganisationEvidence::where('organisation_id', $organisationId)
                        ->whereHas('document', fn ($q) => $q->where('user_id', '<>', $userId))->pluck('document_id')->all());
                    // M7.6b: its own mentorship library files become tombstones first (RESTRICT key).
                    $organisationFiles += $this->documents->tombstoneForOrganisation($organisationId);
                    // M7.7a (§4.4): its programmes' open mentorships end first (`programme_closed`).
                    app(Programmes::class)->closeForOrganisation($organisationId, $actor);
                    MentorshipModule::where('owner_organisation_id', $organisationId)->delete();
                    MentorshipMaterial::where('owner_organisation_id', $organisationId)->delete();
                    Organisation::whereKey($organisationId)->delete();
                    $organisationsDeleted++;
                    $this->audit->record('organisation.deleted', $actor, null, metadata: ['organisation_id' => $organisationId, 'cause' => 'account_deleted']);
                }
            }

            // Documents (D-088 item 9, D-039): keep a tombstone without personal data,
            // remove the stored files after commit. The documents.user_id foreign key is
            // RESTRICT, so the account cannot be deleted while any document still names it.
            $documents = Document::where('user_id', $userId)->lockForUpdate()->get(['id', 'storage_key']);
            $storageKeys = $documents->pluck('storage_key', 'id')->filter()->all() + $organisationFiles;
            // CVs first (Stage 7): their versions and the primary pointer go with them (cascade), and
            // uploaded versions refer to CV files that are turned into tombstones below.
            $cvsDeleted = Cv::where('user_id', $userId)->delete();
            // Evidence links next (6.3): a linked document cannot become a tombstone.
            $linksRemoved = TalentEvidence::where('user_id', $userId)->delete();
            // Organisation evidence this person uploaded leaves the organisations they belonged to (M3.2);
            // a submitted request keeps its snapshot, and the file shows as no longer available.
            OrganisationEvidence::whereIn('document_id', $documents->pluck('id'))->delete();
            if ($orphanEvidence !== []) {
                $orphans = Document::whereIn('id', $orphanEvidence)->whereNull('deleted_at')->lockForUpdate()->get(['id', 'storage_key']);
                $storageKeys += $orphans->pluck('storage_key', 'id')->filter()->all();
                Document::whereIn('id', $orphans->pluck('id'))->update(['deleted_at' => $now, 'storage_key' => null, 'updated_at' => $now]);
            }
            if ($documents->isNotEmpty()) {
                Document::where('user_id', $userId)->update([
                    'user_id' => null, 'original_name' => null, 'sha256' => null, 'storage_key' => null,
                    'deleted_at' => DB::raw('COALESCE(deleted_at, NOW())'), 'updated_at' => $now,
                ]);
            }
            $appealIds = ModerationAppeal::where('user_id', $userId)->lockForUpdate()->pluck('id');

            foreach ($appealIds as $appealId) {
                ModerationAppeal::whereKey($appealId)->update([
                    'user_id' => null, 'entry_id' => null, 'message' => null, 'anonymised_at' => $now,
                ]);
                $this->audit->record('moderation.appeal_anonymised', $actor, null, metadata: ['appeal_id' => $appealId, 'cause' => 'account_deleted']);
            }

            foreach (ModerationException::whereIn('appeal_id', $appealIds)->where('status', 'active')->lockForUpdate()->get() as $exception) {
                $exception->update(['status' => 'ended', 'ended_at' => $now, 'end_reason' => 'account_deleted', 'entry_id' => null]);
                $this->audit->record('moderation.exception_ended', $actor, $exception, metadata: ['exception_id' => $exception->id, 'end_reason' => 'account_deleted']);
            }
            ModerationException::whereIn('appeal_id', $appealIds)->update(['entry_id' => null]);

            foreach (ModerationIdentityAccess::whereIn('appeal_id', $appealIds)->where('notice_status', 'delayed')->lockForUpdate()->get() as $notice) {
                $notice->update(['notice_status' => 'not_deliverable', 'not_deliverable_reason' => 'account_deleted', 'not_deliverable_at' => $now]);
                $this->audit->record('moderation.identity_notice_not_deliverable', $actor, $notice, metadata: ['identity_access_id' => $notice->id, 'reason' => 'account_deleted']);
            }

            $this->audit->record('identity.account_deleted', $actor, null, metadata: [
                'user_id' => $userId, 'appeals_anonymised' => $appealIds->count(), 'documents_tombstoned' => $documents->count(),
                'evidence_links_removed' => $linksRemoved,
                'cvs_deleted' => $cvsDeleted,
                'organisations_deleted' => $organisationsDeleted,
                // M3.5: the person's applications go with the account (cascade), shared files included.
                'applications_deleted' => Application::where('user_id', $userId)->count(),
            ]);

            // M7.4: open mentorships are cancelled so the other person keeps them as "Deleted account";
            // organisation requests offered to this person go back to the coordinators. Their own requests,
            // blocks and request history go with the account (cascade).
            app(Mentorships::class)->closeForDeletedAccount($userId, $actor);
            // M7.7b (P11): programme sessions this person organises are cancelled for the people invited.
            app(ProgrammeSessions::class)->cancelForOrganiser($userId, $actor);

            // M3.8: the person's notifications (no foreign key: Laravel's polymorphic table).
            DB::table('notifications')->where('notifiable_type', User::class)->where('notifiable_id', $userId)->delete();

            // M7.6a, M7.6b: the person's own modules, then their own library items, go before the account.
            // Left to the cascade, the SET NULL keys to this person (created_by, actor_id) fire in the same
            // statement and check versions against materials already removed. Files were tombstoned above.
            MentorshipModule::where('owner_user_id', $userId)->delete();
            MentorshipMaterial::where('owner_user_id', $userId)->delete();
            // M8.3: a trainer's courses go the same way, for the same reason (versions' created_by).
            LearningCourse::whereIn('provider_id', LearningProvider::where('user_id', $userId)->select('id'))->delete();
            // M8.9 (S14): cohort invitations to this person's email go too (memberships go with the account).
            $email = User::whereKey($userId)->value('email');
            if ($email !== null) {
                DB::table('learning_cohort_invitations')->where('email', mb_strtolower($email))->delete();
            }

            // Authorise exactly this one deletion, then withdraw the authorisation.
            DB::selectOne("SELECT set_config('ytp.account_deletion', ?, true)", [(string) $userId]);
            User::whereKey($userId)->delete();
            DB::selectOne("SELECT set_config('ytp.account_deletion', '', true)");

            return $storageKeys;
        });

        // After commit: remove the stored files. A failure leaves the file to the orphan sweep.
        foreach ($storageKeys as $documentId => $key) {
            $this->documents->removeStoredFile($key, (string) $documentId);
        }
    }
}
