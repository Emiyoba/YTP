<?php

namespace App\Modules\Talent\Moderation\Services;

use App\Models\User;
use App\Modules\Audit\AuditLogger;
use App\Modules\Talent\Moderation\Models\ModerationAppeal;
use App\Modules\Talent\Moderation\Models\ModerationException;
use Illuminate\Support\Facades\Auth;

/**
 * Keeps appeals and exceptions consistent when an owner edits, links or
 * deletes an entry (M2_PLAN §1c rule 6). A decision always refers to the
 * appealed wording snapshot, so it can never apply to a different wording.
 * Records are kept; nothing is reactivated. Audit entries hold ids only.
 * (Account deletion is handled by the account-deletion service, P4.)
 */
class ModerationLifecycle
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** The entry's wording changed (edited, or linked to a catalogue/listed entry). */
    public function wordingChanged(string $entryType, string $entryId): void
    {
        foreach (ModerationAppeal::where('entry_type', $entryType)->where('entry_id', $entryId)->where('status', 'pending')->get() as $appeal) {
            $appeal->update(['status' => 'superseded']);
            $this->audit->record('talent.appeal_superseded', $this->actor(), $appeal, metadata: ['appeal_id' => $appeal->id, 'cause' => 'wording_changed']);
        }
        $this->endExceptions($entryType, $entryId, 'wording_changed');
    }

    /** The entry was deleted by its owner. Records stay; the entry link is cleared. */
    public function entryDeleted(string $entryType, string $entryId): void
    {
        foreach (ModerationAppeal::where('entry_type', $entryType)->where('entry_id', $entryId)->get() as $appeal) {
            $changes = ['entry_id' => null];
            if ($appeal->status === 'pending') {
                $changes['status'] = 'withdrawn';
                $this->audit->record('talent.appeal_withdrawn', $this->actor(), $appeal, metadata: ['appeal_id' => $appeal->id, 'cause' => 'entry_deleted']);
            }
            $appeal->update($changes);
        }
        $this->endExceptions($entryType, $entryId, 'entry_deleted');
        ModerationException::where('entry_type', $entryType)->where('entry_id', $entryId)->update(['entry_id' => null]);
    }

    public function endExceptions(string $entryType, string $entryId, string $reason): void
    {
        $this->end(ModerationException::where('entry_type', $entryType)->where('entry_id', $entryId)->where('status', 'active')->get()->all(), $reason, $this->actor());
    }

    public function endExceptionsForRestriction(string $restrictionId, string $reason, ?User $actor): void
    {
        $this->end(ModerationException::where('restriction_id', $restrictionId)->where('status', 'active')->get()->all(), $reason, $actor);
    }

    /** @param list<ModerationException> $exceptions */
    private function end(array $exceptions, string $reason, ?User $actor): void
    {
        foreach ($exceptions as $exception) {
            $exception->update(['status' => 'ended', 'ended_at' => now(), 'end_reason' => $reason]);
            $this->audit->record('moderation.exception_ended', $actor, $exception, metadata: ['exception_id' => $exception->id, 'end_reason' => $reason]);
        }
    }

    private function actor(): ?User
    {
        $user = Auth::user();

        return $user instanceof User ? $user : null;
    }
}
