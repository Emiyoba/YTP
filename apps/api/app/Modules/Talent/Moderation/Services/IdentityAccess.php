<?php

namespace App\Modules\Talent\Moderation\Services;

use App\Models\User;
use App\Modules\Audit\AuditLogger;
use App\Modules\Talent\Moderation\Models\ModerationAppeal;
use App\Modules\Talent\Moderation\Models\ModerationIdentityAccess;
use App\Modules\Talent\Moderation\Models\ModerationNoticeDelayReview;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Identity reveal, owner notices, delays and renewals (M2_PLAN §1c rules 13,
 * 16; D-075 items 3, 8, 11–13; D-079).
 *
 * - One authorised moderator with a documented reason (10–500); no second
 *   approval (D-079). A moderator cannot reveal their own appeal (403).
 * - The reveal returns ONLY first name, last name and email.
 * - The owner is notified in-app unless a documented legal or safety delay
 *   applies; delays are reviewed every 30 days and released automatically at
 *   the deadline (IdentityNoticeReleaser).
 * - Audit entries hold ids and codes only (the reason text stays in the
 *   access record, visible to moderators only).
 */
class IdentityAccess
{
    public const DELAY_DAYS = 30;

    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @param  array{basis: string, reason: string}|null  $delay
     * @return array{access: ModerationIdentityAccess, identity: array{first_name: string, last_name: string, email: string}}
     */
    public function reveal(User $moderator, ModerationAppeal $appeal, string $reason, ?array $delay): array
    {
        return DB::transaction(function () use ($moderator, $appeal, $reason, $delay) {
            $appeal = ModerationAppeal::whereKey($appeal->id)->lockForUpdate()->firstOrFail();
            if ($appeal->user_id === null) {
                throw new ConflictHttpException('The account no longer exists.');
            }
            if ($appeal->user_id === $moderator->id) {
                throw new AccessDeniedHttpException('You cannot reveal the identity on a review you submitted.');
            }
            $owner = User::findOrFail($appeal->user_id);
            $now = now();

            $access = ModerationIdentityAccess::create($delay === null
                ? ['appeal_id' => $appeal->id, 'actor_id' => $moderator->id, 'reason' => $reason, 'created_at' => $now,
                    'notice_status' => 'sent', 'notified_at' => $now]
                : ['appeal_id' => $appeal->id, 'actor_id' => $moderator->id, 'reason' => $reason, 'created_at' => $now,
                    'notice_status' => 'delayed', 'delay_basis' => $delay['basis'], 'delay_reason' => $delay['reason'],
                    'delay_review_due_at' => $now->copy()->addDays(self::DELAY_DAYS)]);

            $this->audit->record('moderation.identity_revealed', $moderator, $access, metadata: ['identity_access_id' => $access->id, 'appeal_id' => $appeal->id]);
            if ($delay !== null) {
                $this->audit->record('moderation.identity_notice_delayed', $moderator, $access, metadata: ['identity_access_id' => $access->id, 'basis' => $delay['basis']]);
            }

            return [
                'access' => $access,
                'identity' => ['first_name' => $owner->first_name, 'last_name' => $owner->last_name, 'email' => $owner->email],
            ];
        });
    }

    /** Renew a delay BEFORE its deadline with a fresh justification; the next deadline is 30 days from now. */
    public function renew(User $moderator, ModerationIdentityAccess $access, string $basis, string $justification): ModerationIdentityAccess
    {
        return DB::transaction(function () use ($moderator, $access, $basis, $justification) {
            $access = ModerationIdentityAccess::whereKey($access->id)->lockForUpdate()->firstOrFail();
            $now = now();
            if ($access->notice_status !== 'delayed' || $access->delay_review_due_at === null || $now->greaterThanOrEqualTo($access->delay_review_due_at)) {
                throw new ConflictHttpException('This delay can no longer be renewed.');
            }
            $next = $now->copy()->addDays(self::DELAY_DAYS);
            ModerationNoticeDelayReview::create([
                'identity_access_id' => $access->id, 'reviewed_by' => $moderator->id, 'basis' => $basis,
                'justification' => $justification, 'reviewed_at' => $now, 'next_review_due_at' => $next,
            ]);
            $access->update(['delay_basis' => $basis, 'delay_review_due_at' => $next]);
            $this->audit->record('moderation.identity_notice_delay_renewed', $moderator, $access, metadata: ['identity_access_id' => $access->id, 'basis' => $basis]);

            return $access;
        });
    }

    /** Release a delayed notice as soon as the justification no longer applies. */
    public function release(User $moderator, ModerationIdentityAccess $access): ModerationIdentityAccess
    {
        return DB::transaction(function () use ($moderator, $access) {
            $access = ModerationIdentityAccess::whereKey($access->id)->lockForUpdate()->firstOrFail();
            if ($access->notice_status !== 'delayed') {
                throw new ConflictHttpException('This notice is not delayed.');
            }
            $now = now();
            if (ModerationAppeal::whereKey($access->appeal_id)->whereNotNull('user_id')->exists()) {
                $access->update(['notice_status' => 'sent', 'release_type' => 'moderator', 'released_by' => $moderator->id, 'notified_at' => $now]);
                $this->audit->record('moderation.identity_notice_sent', $moderator, $access, metadata: ['identity_access_id' => $access->id]);
            } else {
                $access->update(['notice_status' => 'not_deliverable', 'not_deliverable_reason' => 'account_deleted', 'not_deliverable_at' => $now]);
                $this->audit->record('moderation.identity_notice_not_deliverable', $moderator, $access, metadata: ['identity_access_id' => $access->id, 'reason' => 'account_deleted']);
            }

            return $access;
        });
    }

    /**
     * Owner notices (sent only; never delayed, never internal fields).
     *
     * @return list<array{accessed_on: string, case_reference: string}>
     */
    public static function noticesForOwner(ModerationAppeal $appeal): array
    {
        return ModerationIdentityAccess::where('appeal_id', $appeal->id)->where('notice_status', 'sent')->orderBy('created_at')->get()
            ->map(fn (ModerationIdentityAccess $a) => ['accessed_on' => $a->created_at->toDateString(), 'case_reference' => $appeal->case_reference])
            ->values()->all();
    }

    /** Unread notices for one owner: decided appeals and sent identity notices not yet seen (D-079). */
    public static function unseenCount(string $ownerId): int
    {
        $appeals = ModerationAppeal::where('user_id', $ownerId)->whereIn('status', ['upheld', 'exception_granted'])
            ->where(fn ($q) => $q->whereNull('owner_seen_at')->orWhereColumn('owner_seen_at', '<', 'decided_at'))->count();
        $notices = ModerationIdentityAccess::where('notice_status', 'sent')->whereNull('owner_seen_at')
            ->whereIn('appeal_id', ModerationAppeal::where('user_id', $ownerId)->select('id'))->count();

        return $appeals + $notices;
    }

    /**
     * The list timestamp returned with the owner's appeals. Timestamp columns
     * store whole (rounded) seconds, so it is one second before the current
     * second: anything recorded around the moment the list was built stays
     * unread rather than being marked seen without having been shown.
     */
    public static function listAsOf(): Carbon
    {
        return now()->startOfSecond()->subSecond();
    }

    /**
     * Mark as seen only the owner's notices that existed by $asOf (the time
     * the list they were shown was built): decided appeals with
     * decided_at <= as_of and sent identity notices with notified_at <= as_of.
     * Later decisions or releases stay unread. Idempotent; owner-only.
     */
    public static function markSeen(string $ownerId, Carbon $asOf): void
    {
        $now = now();
        ModerationAppeal::where('user_id', $ownerId)->whereIn('status', ['upheld', 'exception_granted'])
            ->where('decided_at', '<=', $asOf)
            ->where(fn ($q) => $q->whereNull('owner_seen_at')->orWhereColumn('owner_seen_at', '<', 'decided_at'))
            ->update(['owner_seen_at' => $now]);
        ModerationIdentityAccess::where('notice_status', 'sent')->whereNull('owner_seen_at')
            ->where('notified_at', '<=', $asOf)
            ->whereIn('appeal_id', ModerationAppeal::where('user_id', $ownerId)->select('id'))
            ->update(['owner_seen_at' => $now]);
    }
}
