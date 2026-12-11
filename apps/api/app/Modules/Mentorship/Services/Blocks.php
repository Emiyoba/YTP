<?php

namespace App\Modules\Mentorship\Services;

use App\Models\User;
use App\Modules\Audit\AuditLogger;
use App\Modules\Mentorship\Models\MentorProfile;
use App\Modules\Mentorship\Models\Mentorship;
use App\Modules\Mentorship\Models\MentorshipBlock;
use App\Modules\Mentorship\Models\MentorshipRequest;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Blocking in mentorship (M7.4, K5, D-156). A block works both ways: the two people no longer find,
 * request or mentor each other; waiting requests between them are cancelled and an open mentorship ends.
 * The blocked person is never told, and the block is not in their data download. The person to block is
 * named through something the blocker can already see (a mentor card, a request or a mentorship), so no
 * account identifier is ever needed or revealed.
 */
class Blocks
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly MentorshipRequests $requests,
        private readonly Mentorships $mentorships,
    ) {}

    /** @return Collection<int, MentorshipBlock> the blocks this person made */
    public function madeBy(User $user): Collection
    {
        return MentorshipBlock::where('blocker_id', $user->id)->orderByDesc('created_at')->get();
    }

    /**
     * @param  string  $from  mentor_profile, request or mentorship
     */
    public function block(User $user, string $from, string $id): MentorshipBlock
    {
        $otherId = $this->resolve($user, $from, $id);
        abort_if($otherId === null || $otherId === $user->id, 404);

        return DB::transaction(function () use ($user, $otherId) {
            User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            $existing = MentorshipBlock::where('blocker_id', $user->id)->where('blocked_id', $otherId)->first();
            if ($existing !== null) {
                return $existing;
            }
            $block = MentorshipBlock::create(['blocker_id' => $user->id, 'blocked_id' => $otherId]);
            $this->requests->cancelForBlock($user, $otherId);
            $this->mentorships->endForBlock($user, $otherId);
            $this->audit->record('mentorship.block.created', $user, $block, metadata: ['block_id' => $block->id]);

            return $block;
        });
    }

    /** Unblocking restores discovery; nothing that was cancelled comes back. */
    public function unblock(User $user, string $blockId): void
    {
        $deleted = MentorshipBlock::whereKey($blockId)->where('blocker_id', $user->id)->delete();
        abort_if($deleted !== 1, 404);
        $this->audit->record('mentorship.block.removed', $user, null, metadata: ['block_id' => $blockId]);
    }

    /** The other person behind something the blocker can see, or null. */
    private function resolve(User $user, string $from, string $id): ?string
    {
        return match ($from) {
            'mentor_profile' => MentorProfile::whereKey($id)->value('user_id'),
            'request' => $this->fromRequest($user, $id),
            'mentorship' => $this->fromMentorship($user, $id),
            default => null,
        };
    }

    private function fromRequest(User $user, string $id): ?string
    {
        $request = MentorshipRequest::find($id);
        if ($request === null) {
            return null;
        }
        // The mentee blocks the mentor they asked (not an organisation, nor a mentor it has not named yet).
        if ($request->mentee_id === $user->id) {
            return $request->mentor_id;
        }
        // The mentor asked, or offered the request, blocks the mentee.
        if ($request->mentor_id === $user->id || $request->offered_mentor_id === $user->id) {
            return $request->mentee_id;
        }

        return null;
    }

    private function fromMentorship(User $user, string $id): ?string
    {
        $mentorship = Mentorship::find($id);

        return match (true) {
            $mentorship === null => null,
            $mentorship->mentor_id === $user->id => $mentorship->mentee_id,
            $mentorship->mentee_id === $user->id => $mentorship->mentor_id,
            default => null,
        };
    }
}
