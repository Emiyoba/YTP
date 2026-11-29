<?php

namespace App\Modules\Talent\Moderation\Services;

use App\Models\User;
use App\Modules\Audit\AuditLogger;
use App\Modules\Talent\Models\TalentLanguage;
use App\Modules\Talent\Models\TalentSkill;
use App\Modules\Talent\Moderation\Models\ContentRestriction;
use App\Modules\Talent\Moderation\Models\ModerationAppeal;
use App\Modules\Talent\Moderation\Models\ModerationException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Appeals and per-entry exceptions (M2_PLAN §1c rules 5–8, 13, 17; D-075,
 * D-077; checkpoint 4.3 P3 decisions).
 *
 * - An appeal NEVER lifts or changes a global restriction.
 * - An exception covers one entry, one restriction and the HMAC of the exact
 *   appealed wording; it never affects anyone else's entries.
 * - Owners never receive the restriction reason, internal notes or who
 *   decided. Moderators never receive the appellant's identity here.
 * - Audit entries hold ids and codes only.
 */
class ModerationAppeals
{
    public const DAILY_LIMIT = 10;

    public const NO_KEY_MESSAGE = 'Exceptions cannot be granted right now. Please try again later.';

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly ExceptionHasher $hasher,
        private readonly TalentContentVisibility $visibility,
    ) {}

    public function submit(User $owner, TalentSkill|TalentLanguage $entry, ?string $message): ModerationAppeal
    {
        $kind = $entry instanceof TalentSkill ? 'skill' : 'language';
        if ($entry->custom_key === null || ! $this->visibility->visibilityStatus($entry)['hidden_from_others']) {
            throw ValidationException::withMessages(['entry' => 'This entry is not hidden, so there is nothing to review.']);
        }

        try {
            return DB::transaction(function () use ($owner, $entry, $kind, $message) {
                // Serialise this user's submissions so the rolling limit cannot be raced.
                User::whereKey($owner->id)->lockForUpdate()->first();
                $this->enforceDailyLimit($owner);

                if (ModerationAppeal::where('entry_type', $kind)->where('entry_id', $entry->id)->where('status', 'pending')->exists()) {
                    throw ValidationException::withMessages(['entry' => 'A review is already pending for this entry.']);
                }
                $restriction = ContentRestriction::where('kind', $kind)->where('term_key', $entry->custom_key)->where('status', 'active')->firstOrFail();

                $appeal = ModerationAppeal::create([
                    'case_reference' => CaseReference::generate(),
                    'user_id' => $owner->id,
                    'entry_type' => $kind,
                    'entry_id' => $entry->id,
                    'restriction_id' => $restriction->id,
                    'wording' => $entry->custom_name,   // exact snapshot
                    'term_key' => $entry->custom_key,
                    'message' => $message,
                    'status' => 'pending',
                ]);
                $this->audit->record('talent.appeal_submitted', $owner, $appeal, metadata: ['appeal_id' => $appeal->id, 'entry_type' => $kind]);

                return $appeal;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['entry' => 'A review is already pending for this entry.']);
        }
    }

    public function withdraw(User $owner, ModerationAppeal $appeal): ModerationAppeal
    {
        if ($appeal->status !== 'pending') {
            throw new ConflictHttpException('Only a pending review can be withdrawn.');
        }
        $appeal->update(['status' => 'withdrawn']);
        $this->audit->record('talent.appeal_withdrawn', $owner, $appeal, metadata: ['appeal_id' => $appeal->id, 'cause' => 'owner']);

        return $appeal;
    }

    public function uphold(User $moderator, ModerationAppeal $appeal, ?string $noteForOwner, ?string $internalNote): ModerationAppeal
    {
        return DB::transaction(function () use ($moderator, $appeal, $noteForOwner, $internalNote) {
            $appeal = $this->lockPending($moderator, $appeal);
            $appeal->update([
                'status' => 'upheld', 'decided_by' => $moderator->id, 'decided_at' => now(),
                'decision_note_for_owner' => $noteForOwner, 'internal_note' => $internalNote,
            ]);
            $this->audit->record('moderation.appeal_upheld', $moderator, $appeal, metadata: ['appeal_id' => $appeal->id]);

            return $appeal;
        });
    }

    public function grantException(User $moderator, ModerationAppeal $appeal, string $rationale, ?string $noteForOwner, ?string $internalNote): ModerationException
    {
        try {
            $this->hasher->currentVersion();
        } catch (RuntimeException) {
            throw new HttpException(503, self::NO_KEY_MESSAGE); // fail closed: grant nothing
        }

        return DB::transaction(function () use ($moderator, $appeal, $rationale, $noteForOwner, $internalNote) {
            $appeal = $this->lockPending($moderator, $appeal);

            $restriction = ContentRestriction::whereKey($appeal->restriction_id)->lockForUpdate()->first();
            if ($restriction === null || ! $restriction->isActive()) {
                throw new ConflictHttpException('The restriction for this case is no longer active.');
            }
            $entry = $this->entry($appeal);
            // Tied to the exact snapshot: never grant for a different wording.
            if ($entry === null || $appeal->wording === null || $entry->custom_name !== $appeal->wording) {
                throw new ConflictHttpException('The entry no longer has the wording that was appealed.');
            }

            $hash = $this->hasher->hashCurrent($appeal->wording);
            try {
                $exception = ModerationException::create([
                    'appeal_id' => $appeal->id,
                    'restriction_id' => $restriction->id,
                    'entry_type' => $appeal->entry_type,
                    'entry_id' => $entry->id,
                    'wording_hmac' => $hash['hmac'],
                    'hmac_key_version' => $hash['version'],
                    'rationale' => $rationale,
                    'granted_by' => $moderator->id,
                    'granted_at' => now(),
                    'status' => 'active',
                ]);
            } catch (UniqueConstraintViolationException) {
                throw new ConflictHttpException('This entry already has an active exception.');
            }
            $appeal->update([
                'status' => 'exception_granted', 'decided_by' => $moderator->id, 'decided_at' => now(),
                'decision_note_for_owner' => $noteForOwner, 'internal_note' => $internalNote,
            ]);
            $this->audit->record('moderation.exception_granted', $moderator, $exception, metadata: [
                'exception_id' => $exception->id, 'appeal_id' => $appeal->id,
                'restriction_id' => $restriction->id, 'key_version' => $hash['version'],
            ]);

            return $exception;
        });
    }

    /** @return array<string, mixed> What an OWNER may see about their own appeal. */
    public static function presentForOwner(ModerationAppeal $appeal): array
    {
        return [
            'id' => $appeal->id,
            'case_reference' => $appeal->case_reference,
            'entry_type' => $appeal->entry_type,
            'entry_removed' => $appeal->entry_id === null,
            'wording' => $appeal->redacted_at ? null : $appeal->wording,
            'wording_redacted' => $appeal->redacted_at !== null,
            'message' => $appeal->message,
            'status' => $appeal->status,
            'decision_note_for_owner' => $appeal->decision_note_for_owner,
            'submitted_at' => $appeal->created_at?->toIso8601ZuluString(),
            'decided_at' => $appeal->decided_at?->toIso8601ZuluString(),
        ];
    }

    /**
     * What a MODERATOR sees: pseudonymous (no user id, name or email). The
     * history covers earlier appeals on the SAME entry only.
     *
     * @return array<string, mixed>
     */
    public static function presentForModerator(ModerationAppeal $appeal): array
    {
        $restriction = ContentRestriction::find($appeal->restriction_id);
        $history = $appeal->entry_id === null ? collect() : ModerationAppeal::where('entry_type', $appeal->entry_type)
            ->where('entry_id', $appeal->entry_id)->whereKeyNot($appeal->id)->orderBy('created_at')->get()
            ->map(fn (ModerationAppeal $a) => ['case_reference' => $a->case_reference, 'status' => $a->status, 'submitted_at' => $a->created_at?->toIso8601ZuluString(), 'decided_at' => $a->decided_at?->toIso8601ZuluString()]);

        return [
            'id' => $appeal->id,
            'case_reference' => $appeal->case_reference,
            'entry_type' => $appeal->entry_type,
            'entry_removed' => $appeal->entry_id === null,
            'wording' => $appeal->redacted_at ? null : $appeal->wording,
            'wording_redacted' => $appeal->redacted_at !== null,
            'message' => $appeal->message,
            'status' => $appeal->status,
            'restriction' => $restriction ? ['id' => $restriction->id, 'kind' => $restriction->kind, 'reason' => $restriction->reason, 'status' => $restriction->status] : null,
            'decision_note_for_owner' => $appeal->decision_note_for_owner,
            'internal_note' => $appeal->internal_note,
            'submitted_at' => $appeal->created_at?->toIso8601ZuluString(),
            'decided_at' => $appeal->decided_at?->toIso8601ZuluString(),
            'history' => $history->values(),
        ];
    }

    private function lockPending(User $moderator, ModerationAppeal $appeal): ModerationAppeal
    {
        $appeal = ModerationAppeal::whereKey($appeal->id)->lockForUpdate()->firstOrFail();
        // P3 decision 2: nobody decides an appeal they submitted.
        if ($appeal->user_id !== null && $appeal->user_id === $moderator->id) {
            throw new AccessDeniedHttpException('You cannot decide a review you submitted.');
        }
        if ($appeal->status !== 'pending') {
            throw new ConflictHttpException('This review has already been closed.');
        }

        return $appeal;
    }

    private function entry(ModerationAppeal $appeal): TalentSkill|TalentLanguage|null
    {
        if ($appeal->entry_id === null) {
            return null;
        }
        $model = $appeal->entry_type === 'skill' ? TalentSkill::class : TalentLanguage::class;

        return $model::whereKey($appeal->entry_id)->lockForUpdate()->first();
    }

    private function enforceDailyLimit(User $owner): void
    {
        $since = now()->subDay();
        $recent = ModerationAppeal::where('user_id', $owner->id)->where('created_at', '>', $since)->orderBy('created_at')->pluck('created_at');
        if ($recent->count() < self::DAILY_LIMIT) {
            return;
        }
        /** @var Carbon $oldest */
        $oldest = $recent->first();
        $retryAt = $oldest->copy()->addDay();
        $seconds = max(1, (int) ceil(now()->diffInSeconds($retryAt, false)));

        throw new HttpResponseException(response()->json([
            'message' => 'You can request up to '.self::DAILY_LIMIT.' reviews in any 24 hours.',
            'retry_at' => $retryAt->toIso8601ZuluString(),
        ], 429, ['Retry-After' => (string) $seconds]));
    }
}
