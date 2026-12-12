<?php

namespace App\Modules\Mentorship\Services;

use App\Models\User;
use App\Modules\Audit\AuditLogger;
use App\Modules\Mentorship\Models\Mentorship;
use App\Modules\Mentorship\Models\MentorshipEvent;
use App\Modules\Mentorship\Models\MentorshipProgramme;
use App\Modules\Mentorship\Models\MentorshipRequest;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Mentorships (M7.4, K1, D-156): started by an accepted request, ended by either person. Capacity counts
 * every active or paused mentorship of the mentor. Ending for a block, a removed Mentor role or a deleted
 * account happens here too; the other person keeps the record.
 */
class Mentorships
{
    public function __construct(private readonly AuditLogger $audit, private readonly MentorshipNotices $notices) {}

    /** Active or paused mentorships a mentor holds (what counts against `max_active_mentees`). */
    public function openCount(string $mentorId): int
    {
        return Mentorship::where('mentor_id', $mentorId)->whereIn('status', Mentorship::OPEN)->count();
    }

    public function openBetween(string $mentorId, string $menteeId): bool
    {
        return Mentorship::where('mentor_id', $mentorId)->where('mentee_id', $menteeId)->whereIn('status', Mentorship::OPEN)->exists();
    }

    /** The person's mentorships as mentor or mentee, open ones first. @return Collection<int, Mentorship> */
    public function forPerson(User $user, string $as): Collection
    {
        return Mentorship::with(['mentor:id,first_name,last_name', 'mentee:id,first_name,last_name', 'organisation:id,name', 'request.topics'])
            ->where($as === 'mentor' ? 'mentor_id' : 'mentee_id', $user->id)
            ->orderByRaw("CASE WHEN status IN ('active', 'paused') THEN 0 ELSE 1 END")->orderByDesc('started_at')->orderByDesc('id')->limit(100)->get();
    }

    /** Either person pauses an active mentorship, or resumes a paused one (M7.5a §4.2). The other is told. */
    public function pause(User $user, string $mentorshipId, bool $resume, ?string $note): Mentorship
    {
        $mentorship = DB::transaction(function () use ($user, $mentorshipId, $resume, $note) {
            $mentorship = Mentorship::whereKey($mentorshipId)->where(fn ($q) => $q->where('mentor_id', $user->id)->orWhere('mentee_id', $user->id))
                ->lockForUpdate()->first();
            abort_if($mentorship === null, 404);
            if ($mentorship->status !== ($resume ? Mentorship::PAUSED : Mentorship::ACTIVE)) {
                throw ValidationException::withMessages(['mentorship' => $resume ? 'This mentorship is not paused.' : 'Only an active mentorship can be paused.']);
            }
            $before = $mentorship->status;
            $mentorship->forceFill(['status' => $resume ? Mentorship::ACTIVE : Mentorship::PAUSED])->save();
            app(MentorshipWork::class)->mentorshipEvent($mentorship, $user, $resume ? 'resumed' : 'paused', $note, ['from' => $before]);

            return $mentorship;
        });
        $other = User::find($mentorship->otherId($user->id));
        if ($other !== null) {
            app(WorkNotices::class)->paused($mentorship, $user, $other, $resume);
        }

        return $mentorship;
    }

    /** Either person ends an open mentorship (completed). */
    public function end(User $user, string $mentorshipId, ?string $note): Mentorship
    {
        $mentorship = DB::transaction(function () use ($user, $mentorshipId, $note) {
            $mentorship = Mentorship::whereKey($mentorshipId)->where(fn ($q) => $q->where('mentor_id', $user->id)->orWhere('mentee_id', $user->id))
                ->lockForUpdate()->first();
            abort_if($mentorship === null || ! $mentorship->isOpen(), 404);
            $reason = $mentorship->mentor_id === $user->id ? 'by_mentor' : 'by_mentee';
            $this->close($mentorship, Mentorship::COMPLETED, $user, $reason, $note);
            app(Sessions::class)->cancelForMentorship($mentorship, $user, array_filter([$mentorship->otherId($user->id)]));

            return $mentorship;
        });
        $mentorIsActor = $mentorship->mentor_id === $user->id;
        $other = $mentorIsActor ? $mentorship->mentee : $mentorship->mentor;
        if ($other !== null) {
            $this->notices->ended($other, "{$user->full_name} has ended your mentorship on YTP.", ! $mentorIsActor);
        }

        return $mentorship;
    }

    /** A block ends an open mentorship between the two people, in either direction (K5). Nothing is sent. */
    public function endForBlock(User $blocker, string $otherId): void
    {
        $rows = Mentorship::whereIn('status', Mentorship::OPEN)
            ->where(fn ($q) => $q->where(fn ($a) => $a->where('mentor_id', $blocker->id)->where('mentee_id', $otherId))
                ->orWhere(fn ($b) => $b->where('mentor_id', $otherId)->where('mentee_id', $blocker->id)))
            ->lockForUpdate()->get();
        foreach ($rows as $mentorship) {
            $this->close($mentorship, Mentorship::CANCELLED, $blocker, 'blocked', null);
            // The blocked person learns only that the sessions were cancelled (M7.5a §4.2).
            app(Sessions::class)->cancelForMentorship($mentorship, $blocker, [$otherId]);
        }
    }

    /**
     * K7: losing the Mentor role ends the person's mentorships as mentor. The mentee is told the mentorship
     * ended, not why.
     */
    public function endForRoleLoss(string $mentorId, ?User $actor): void
    {
        $ended = [];
        foreach (Mentorship::with(['mentor', 'mentee'])->where('mentor_id', $mentorId)->whereIn('status', Mentorship::OPEN)->lockForUpdate()->get() as $mentorship) {
            $this->close($mentorship, Mentorship::CANCELLED, $actor, 'role_removed', null);
            app(Sessions::class)->cancelForMentorship($mentorship, $actor, array_filter([$mentorship->mentee_id]));
            $ended[] = $mentorship;
        }
        foreach ($ended as $mentorship) {
            if ($mentorship->mentee !== null) {
                $this->notices->ended($mentorship->mentee, "Your mentorship with {$mentorship->mentor?->full_name} has ended. You can find another mentor on YTP.", false);
            }
        }
    }

    /**
     * Before an account is deleted (M7_1_DESIGN §7): its open mentorships are cancelled so the other
     * person keeps them as "Deleted account"; requests waiting for it are cancelled (the mentee keeps
     * them); organisation requests offered to it go back to the coordinators. Its own requests go with the
     * account (cascade).
     */
    public function closeForDeletedAccount(string $userId, ?User $actor): void
    {
        $others = [];
        foreach (Mentorship::with(['mentor', 'mentee'])->whereIn('status', Mentorship::OPEN)
            ->where(fn ($q) => $q->where('mentor_id', $userId)->orWhere('mentee_id', $userId))->lockForUpdate()->get() as $mentorship) {
            $this->close($mentorship, Mentorship::CANCELLED, null, 'account_deleted', null);
            $otherIsMentor = $mentorship->mentee_id === $userId;
            $other = $otherIsMentor ? $mentorship->mentor : $mentorship->mentee;
            app(Sessions::class)->cancelForMentorship($mentorship, null, array_filter([$other?->id]));
            if ($other !== null) {
                $others[] = [$other, $otherIsMentor];
            }
        }
        app(MentorshipRequests::class)->cancelForDeletedMentor($userId, $actor);
        app(MentorshipRequests::class)->returnOffers($userId, $actor, 'the mentor it was offered to has closed their YTP account.');
        // M7.7a: programme offers waiting for this person go back to waiting for a mentor.
        app(ProgrammeParticipants::class)->returnOffers($userId, $actor);
        foreach ($others as [$other, $isMentor]) {
            $this->notices->ended($other, 'One of your mentorships has ended because the other person closed their YTP account.', $isMentor);
        }
    }

    /**
     * M7.9a (T7): moderation suspends an open mentorship. Nothing can be written while it is suspended; upcoming
     * sessions are cancelled for both. The record and its shares stay as they are.
     */
    public function suspendForModeration(Mentorship $mentorship, User $moderator): void
    {
        $before = $mentorship->status;
        $mentorship->forceFill(['status' => Mentorship::SUSPENDED])->save();
        MentorshipEvent::create(['mentorship_id' => $mentorship->id, 'actor_id' => $moderator->id, 'event' => 'suspended']);
        app(Sessions::class)->cancelForMentorship($mentorship, $moderator, array_values(array_filter([$mentorship->mentor_id, $mentorship->mentee_id])));
        $this->audit->record('mentorship.mentorship.suspended', $moderator, $mentorship, ['status' => $before], ['status' => Mentorship::SUSPENDED], ['mentorship_id' => $mentorship->id]);
    }

    /**
     * M7.9a (T7): moderation ends a mentorship (open or suspended). Shares and modules end with it, as for any end.
     */
    public function endForModeration(Mentorship $mentorship, User $moderator): void
    {
        $this->close($mentorship, Mentorship::TERMINATED, $moderator, 'moderation', null);
        app(Sessions::class)->cancelForMentorship($mentorship, $moderator, array_values(array_filter([$mentorship->mentor_id, $mentorship->mentee_id])));
    }

    /**
     * M7.9a (T7, T8): moderation reinstates a suspended mentorship, or one it ended. It becomes active again unless
     * the two people already have another open mentorship. Materials and modules that ended with it stay ended;
     * the mentor can share them again.
     */
    public function reinstateForModeration(Mentorship $mentorship, User $moderator): void
    {
        if ($mentorship->mentor_id === null || $mentorship->mentee_id === null) {
            abort(409, 'One of the two people has closed their account, so this mentorship cannot be reinstated.');
        }
        if (Mentorship::where('id', '<>', $mentorship->id)->where('mentor_id', $mentorship->mentor_id)->where('mentee_id', $mentorship->mentee_id)->whereIn('status', Mentorship::OPEN)->exists()) {
            abort(409, 'These two people already have another open mentorship.');
        }
        $before = $mentorship->status;
        $mentorship->forceFill(['status' => Mentorship::ACTIVE, 'ended_at' => null, 'ended_by' => null, 'end_reason' => null, 'end_note' => null])->save();
        MentorshipEvent::create(['mentorship_id' => $mentorship->id, 'actor_id' => $moderator->id, 'event' => 'reinstated']);
        $this->audit->record('mentorship.mentorship.reinstated', $moderator, $mentorship, ['status' => $before], ['status' => Mentorship::ACTIVE], ['mentorship_id' => $mentorship->id]);
    }

    public function start(MentorshipRequest $request, string $mentorId, User $actor): Mentorship
    {
        $mentorship = Mentorship::create([
            'mentor_id' => $mentorId, 'mentee_id' => $request->mentee_id, 'organisation_id' => $request->organisation_id,
            'request_id' => $request->id, 'status' => Mentorship::ACTIVE, 'started_at' => now(),
        ]);
        MentorshipEvent::create(['mentorship_id' => $mentorship->id, 'actor_id' => $actor->id, 'event' => 'started']);
        $this->audit->record('mentorship.mentorship.started', $actor, $mentorship, metadata: [
            'mentorship_id' => $mentorship->id, 'request_id' => $request->id, 'organisation_id' => $request->organisation_id,
        ]);

        return $mentorship;
    }

    /** M7.7a (P5): a programme mentor accepted an offered participant. */
    public function startFromProgramme(MentorshipProgramme $programme, string $menteeId, User $mentor): Mentorship
    {
        $mentorship = Mentorship::create([
            'mentor_id' => $mentor->id, 'mentee_id' => $menteeId, 'organisation_id' => $programme->organisation_id,
            'programme_id' => $programme->id, 'status' => Mentorship::ACTIVE, 'started_at' => now(),
        ]);
        MentorshipEvent::create(['mentorship_id' => $mentorship->id, 'actor_id' => $mentor->id, 'event' => 'started']);
        $this->audit->record('mentorship.mentorship.started', $mentor, $mentorship, metadata: [
            'mentorship_id' => $mentorship->id, 'programme_id' => $programme->id, 'organisation_id' => $programme->organisation_id,
        ]);

        return $mentorship;
    }

    /**
     * M7.7a (P8, P9, §4.4): a programme mentorship ends because of the programme (it completed or closed, the
     * participant left or was removed, or the mentor left the programme). Sessions are cancelled for both.
     * With $notify, the mentor is told by email after commit when someone else ended it; the participant is
     * told by the programme's own notices.
     */
    public function endForProgramme(Mentorship $mentorship, string $reason, ?User $actor, bool $notify = true): void
    {
        $status = $reason === 'programme_completed' ? Mentorship::COMPLETED : Mentorship::CANCELLED;
        $this->close($mentorship, $status, $actor, $reason, null);
        app(Sessions::class)->cancelForMentorship($mentorship, $actor, array_values(array_filter([$mentorship->mentor_id, $mentorship->mentee_id], fn ($id) => $id !== null && $id !== $actor?->id)));
        if (! $notify || $reason === 'mentor_left_programme') {
            return;
        }
        $line = match ($reason) {
            'left_programme' => 'Your programme mentorship has ended because the participant left the programme.',
            'removed_from_programme' => 'Your programme mentorship has ended because the participant is no longer in the programme.',
            default => 'Your programme mentorship has ended.',
        };
        $mentor = $mentorship->mentor_id !== null && $mentorship->mentor_id !== $actor?->id ? User::find($mentorship->mentor_id) : null;
        if ($mentor !== null) {
            DB::afterCommit(fn () => $this->notices->ended($mentor, $line, true));
        }
    }

    private function close(Mentorship $mentorship, string $status, ?User $actor, string $reason, ?string $note): void
    {
        $before = $mentorship->status;
        $mentorship->forceFill(['status' => $status, 'ended_at' => now(), 'ended_by' => $actor?->id, 'end_reason' => $reason, 'end_note' => $note ?: null])->save();
        MentorshipEvent::create(['mentorship_id' => $mentorship->id, 'actor_id' => $actor?->id, 'event' => 'ended', 'note' => $reason]);
        // N6 (M7.6a, M7.6b): shared materials and assigned modules stop being available with the mentorship.
        app(Library::class)->endForMentorship($mentorship, $actor);
        app(Modules::class)->endForMentorship($mentorship, $actor);
        // M7.7a (P9): a programme participant whose mentorship ended waits for a new mentor.
        app(ProgrammeParticipants::class)->mentorshipEnded($mentorship, $reason, $actor);
        $this->audit->record('mentorship.mentorship.ended', $actor, $mentorship, ['status' => $before], ['status' => $status], [
            'mentorship_id' => $mentorship->id, 'reason' => $reason,
        ]);
    }
}
