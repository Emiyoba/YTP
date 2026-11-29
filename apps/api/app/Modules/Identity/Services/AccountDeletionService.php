<?php

namespace App\Modules\Identity\Services;

use App\Models\User;
use App\Modules\Audit\AuditLogger;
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
 *  4. audit everything through AuditLogger (ids only);
 *  5. authorise exactly one deletion with the transaction-local marker,
 *     delete the user (profile rows cascade), and clear the marker at once.
 *
 * Never deletes moderation records, audit entries or catalogue rows. The
 * database guard refuses any other deletion of users (an accidental-bypass
 * guard, not a security boundary: D-078).
 */
class AccountDeletionService
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function delete(User $user, ?User $actor = null): void
    {
        DB::transaction(function () use ($user, $actor) {
            $userId = $user->getKey();
            $now = now();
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
                'user_id' => $userId, 'appeals_anonymised' => $appealIds->count(),
            ]);

            // Authorise exactly this one deletion, then withdraw the authorisation.
            DB::selectOne("SELECT set_config('ytp.account_deletion', ?, true)", [(string) $userId]);
            User::whereKey($userId)->delete();
            DB::selectOne("SELECT set_config('ytp.account_deletion', '', true)");
        });
    }
}
