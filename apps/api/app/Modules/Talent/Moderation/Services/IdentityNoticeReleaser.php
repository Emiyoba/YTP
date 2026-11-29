<?php

namespace App\Modules\Talent\Moderation\Services;

use App\Modules\Audit\AuditLogger;
use App\Modules\Talent\Moderation\Models\ModerationAppeal;
use App\Modules\Talent\Moderation\Models\ModerationIdentityAccess;
use Illuminate\Support\Facades\DB;

/**
 * Automatic release of delayed identity-access notices whose 30-day review
 * deadline has passed without renewal (M2_PLAN §1c rule 16, D-075 item 13).
 *
 * IDEMPOTENT: each row is released by ONE conditional UPDATE
 * (notice_status = 'delayed' AND delay_review_due_at <= now) inside a
 * transaction; only the call whose UPDATE changed the row writes the audit
 * event. The scheduled command and the read-time backstop share this code,
 * so a notice is never released, audited or shown twice.
 */
class IdentityNoticeReleaser
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** Release every due notice, optionally only those for one owner (read-time backstop). */
    public function releaseDue(?string $ownerId = null): int
    {
        $ids = ModerationIdentityAccess::query()
            ->where('notice_status', 'delayed')->where('delay_review_due_at', '<=', now())
            ->when($ownerId, fn ($q) => $q->whereIn('appeal_id', ModerationAppeal::where('user_id', $ownerId)->select('id')))
            ->pluck('id');

        $released = 0;
        foreach ($ids as $id) {
            $released += $this->releaseOne($id) ? 1 : 0;
        }

        return $released;
    }

    /** True only for the single call that actually released this notice. */
    public function releaseOne(string $id): bool
    {
        return DB::transaction(function () use ($id) {
            $access = ModerationIdentityAccess::whereKey($id)->lockForUpdate()->first();
            if ($access === null) {
                return false;
            }
            $ownerExists = ModerationAppeal::whereKey($access->appeal_id)->whereNotNull('user_id')->exists();
            $now = now();
            $changes = $ownerExists
                ? ['notice_status' => 'sent', 'release_type' => 'automatic', 'released_by' => null, 'notified_at' => $now]
                : ['notice_status' => 'not_deliverable', 'not_deliverable_reason' => 'account_deleted', 'not_deliverable_at' => $now];

            $updated = ModerationIdentityAccess::whereKey($id)
                ->where('notice_status', 'delayed')->where('delay_review_due_at', '<=', $now)
                ->update($changes);
            if ($updated !== 1) {
                return false; // already released, renewed or not yet due
            }
            $this->audit->record(
                $ownerExists ? 'moderation.identity_notice_auto_released' : 'moderation.identity_notice_not_deliverable',
                null, $access,
                metadata: ['identity_access_id' => $id, 'reason' => $ownerExists ? 'delay_review_expired' : 'account_deleted'],
            );

            return true;
        });
    }
}
