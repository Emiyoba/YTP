<?php

namespace App\Modules\Mentorship\Services;

use App\Models\User;
use App\Modules\Mentorship\Models\Mentorship;
use App\Modules\Mentorship\Models\MentorshipSession as Session;
use App\Modules\Mentorship\Models\MentorshipSessionParticipant as Participant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Online one-to-one sessions (M7_PLAN §4.5, M7.5a §4.4, D-161). The mentee books one of the mentor's free
 * times (scheduled at once) or either person proposes a time that the other confirms. Either may ask to
 * reschedule or cancel; after the end either records the outcome and the other may dispute it within 7
 * days. Booking, confirming and rescheduling lock both people's rows (in a fixed order) and check for
 * overlapping sessions, so two people can never take the same time. Limits (L4): at most 4 upcoming
 * sessions per mentorship, 24 hours to 90 days ahead, 30 to 90 minutes. The meeting link is set by the
 * organiser (the mentor) and checked against the allow-list (L2).
 */
class Sessions
{
    public const DEFAULT_TITLE = 'Mentorship session';

    public function __construct(private readonly MentorshipWork $work, private readonly FreeTimes $free, private readonly WorkNotices $notices) {}

    /** The session, if the user takes part in it (a participant removed from a group session no longer does); otherwise 404. */
    public function session(User $user, string $sessionId, bool $lock = false): Session
    {
        $query = Session::whereKey($sessionId)->whereIn('id', Participant::where('user_id', $user->id)->where('response', '<>', 'removed')->select('session_id'));
        $session = ($lock ? $query->lockForUpdate() : $query)->first();
        abort_if($session === null, 404);

        return $session;
    }

    /** @param array{starts_at: string, title?: ?string, objectives?: ?string} $data @return array{0: Session, 1: ?string} */
    public function book(User $user, string $mentorshipId, array $data): array
    {
        $session = DB::transaction(function () use ($user, $mentorshipId, $data) {
            $mentorship = $this->activeMentorship($user, $mentorshipId);
            if ($this->work->isMentor($mentorship, $user)) {
                throw ValidationException::withMessages(['starts_at' => 'Only the mentee books a free time. You can propose a time instead.']);
            }
            $this->lockPeople($mentorship);
            $this->checkUpcomingLimit($mentorship);
            $time = $this->free->find($mentorship, CarbonImmutable::parse($data['starts_at'])->setTimezone('UTC'));
            if ($time === null) {
                throw ValidationException::withMessages(['starts_at' => 'That time is no longer free. Choose another one.']);
            }
            $session = $this->create($mentorship, $user, $time['starts_at'], (int) $time['starts_at']->diffInMinutes($time['ends_at']), $data, Session::SCHEDULED, true);
            $this->work->sessionEvent($session, $user, 'booked');

            return $session;
        });
        $this->tell($session, 'booked', $user);

        return [$session, $this->work->onlineOnlyWarning($data['title'] ?? null, $data['objectives'] ?? null)];
    }

    /** @param array{starts_at: string, duration_minutes: int, title?: ?string, objectives?: ?string} $data @return array{0: Session, 1: ?string} */
    public function propose(User $user, string $mentorshipId, array $data): array
    {
        $session = DB::transaction(function () use ($user, $mentorshipId, $data) {
            $mentorship = $this->activeMentorship($user, $mentorshipId);
            $this->lockPeople($mentorship);
            $this->checkUpcomingLimit($mentorship);
            $start = $this->checkedStart($data['starts_at'], 'starts_at');
            $minutes = (int) $data['duration_minutes'];
            if ($this->free->clash([$mentorship->mentor_id, $mentorship->mentee_id], $start, $start->addMinutes($minutes), fixedOnly: true)) {
                throw ValidationException::withMessages(['starts_at' => 'One of you already has a session at that time.']);
            }
            $session = $this->create($mentorship, $user, $start, $minutes, $data, Session::PROPOSED, false);
            $this->work->sessionEvent($session, $user, 'proposed');

            return $session;
        });
        $this->tell($session, 'proposed', $user);

        return [$session, $this->work->onlineOnlyWarning($data['title'] ?? null, $data['objectives'] ?? null)];
    }

    public function confirm(User $user, string $sessionId): Session
    {
        $session = DB::transaction(function () use ($user, $sessionId) {
            [$session, $mentorship] = $this->lockedOneToOne($user, $sessionId, Session::PROPOSED);
            if ($session->proposed_by === $user->id) {
                throw ValidationException::withMessages(['session' => 'The other person confirms the time you proposed.']);
            }
            if (! $session->starts_at->isFuture()) {
                throw ValidationException::withMessages(['session' => 'This proposed time has passed.']);
            }
            $this->requireActive($mentorship);
            if ($this->free->clash([$mentorship->mentor_id, $mentorship->mentee_id], CarbonImmutable::instance($session->starts_at), CarbonImmutable::instance($session->ends_at), $session->id, true)) {
                throw ValidationException::withMessages(['session' => 'One of you already has a session at that time.']);
            }
            $session->status = Session::SCHEDULED;
            $session->save();
            Participant::where('session_id', $session->id)->where('user_id', $user->id)->update(['response' => 'accepted', 'updated_at' => now()]);
            $this->work->sessionEvent($session, $user, 'confirmed');

            return $session;
        });
        $this->tell($session, 'confirmed', $user);

        return $session;
    }

    public function decline(User $user, string $sessionId, ?string $note): Session
    {
        $session = DB::transaction(function () use ($user, $sessionId, $note) {
            [$session] = $this->lockedOneToOne($user, $sessionId, Session::PROPOSED);
            if ($session->proposed_by === $user->id) {
                throw ValidationException::withMessages(['session' => 'Cancel your own proposal instead.']);
            }
            $this->cancelRow($session, $user, 'declined', $note);
            Participant::where('session_id', $session->id)->where('user_id', $user->id)->update(['response' => 'declined', 'updated_at' => now()]);
            $this->work->sessionEvent($session, $user, 'declined', $note);

            return $session;
        });
        $this->tell($session, 'declined', $user, $note);

        return $session;
    }

    /** @param array{starts_at: string, duration_minutes?: ?int, note?: ?string} $data */
    public function reschedule(User $user, string $sessionId, array $data): Session
    {
        $session = DB::transaction(function () use ($user, $sessionId, $data) {
            [$session, $mentorship] = $this->lockedOneToOne($user, $sessionId, Session::SCHEDULED);
            $this->requireActive($mentorship);
            if (! $session->starts_at->isFuture()) {
                throw ValidationException::withMessages(['session' => 'This session has already started.']);
            }
            $start = $this->checkedStart($data['starts_at'], 'starts_at');
            $minutes = (int) ($data['duration_minutes'] ?? $session->duration_minutes);
            if ($this->free->clash([$mentorship->mentor_id, $mentorship->mentee_id], $start, $start->addMinutes($minutes), $session->id, true)) {
                throw ValidationException::withMessages(['starts_at' => 'One of you already has a session at that time.']);
            }
            $session->forceFill(['status' => Session::RESCHEDULE_REQUESTED, 'reschedule_starts_at' => $start, 'reschedule_duration' => $minutes, 'reschedule_by' => $user->id])->save();
            $this->work->sessionEvent($session, $user, 'reschedule_requested', $data['note'] ?? null);

            return $session;
        });
        $this->tell($session, 'reschedule_requested', $user, $data['note'] ?? null);

        return $session;
    }

    public function answerReschedule(User $user, string $sessionId, bool $accept): Session
    {
        $session = DB::transaction(function () use ($user, $sessionId, $accept) {
            [$session, $mentorship] = $this->lockedOneToOne($user, $sessionId, Session::RESCHEDULE_REQUESTED);
            if ($accept) {
                if ($session->reschedule_by === $user->id) {
                    throw ValidationException::withMessages(['session' => 'The other person accepts the new time you asked for.']);
                }
                $this->requireActive($mentorship);
                $start = CarbonImmutable::instance($session->reschedule_starts_at);
                if (! $start->isFuture() || $this->free->clash([$mentorship->mentor_id, $mentorship->mentee_id], $start, $start->addMinutes((int) $session->reschedule_duration), $session->id, true)) {
                    throw ValidationException::withMessages(['session' => 'The new time is no longer possible.']);
                }
                $session->forceFill(['starts_at' => $start, 'duration_minutes' => $session->reschedule_duration, 'ends_at' => $start->addMinutes((int) $session->reschedule_duration),
                    'sequence' => $session->sequence + 1]);
                Participant::where('session_id', $session->id)->update(['reminded_at' => null, 'updated_at' => now()]);
            }
            $session->forceFill(['status' => Session::SCHEDULED, 'reschedule_starts_at' => null, 'reschedule_duration' => null, 'reschedule_by' => null])->save();
            $this->work->sessionEvent($session, $user, $accept ? 'rescheduled' : 'reschedule_declined');

            return $session;
        });
        $this->tell($session, $accept ? 'rescheduled' : 'reschedule_declined', $user);

        return $session;
    }

    public function cancel(User $user, string $sessionId, ?string $reason): Session
    {
        $session = DB::transaction(function () use ($user, $sessionId, $reason) {
            $session = $this->session($user, $sessionId, true);
            if (! in_array($session->status, Session::UPCOMING, true) || ! $session->starts_at->isFuture()) {
                throw ValidationException::withMessages(['session' => 'Only a session that has not started can be cancelled.']);
            }
            if (in_array($session->kind, Session::MANY, true) && $session->organiser_id !== $user->id) {
                throw ValidationException::withMessages(['session' => 'Only the organiser cancels this session. You can decline it instead.']);
            }
            $this->cancelRow($session, $user, 'cancelled', $reason);
            $this->work->sessionEvent($session, $user, 'cancelled', $reason);

            return $session;
        });
        $this->tell($session, 'cancelled', $user, $reason);

        return $session;
    }

    public function outcome(User $user, string $sessionId, string $outcome): Session
    {
        return DB::transaction(function () use ($user, $sessionId, $outcome) {
            $session = $this->session($user, $sessionId, true);
            if ($session->status !== Session::SCHEDULED || $session->ends_at->isFuture()) {
                throw ValidationException::withMessages(['session' => 'The outcome can be recorded once the session has ended.']);
            }
            if (in_array($session->kind, Session::MANY, true) && $session->organiser_id !== $user->id) {
                throw ValidationException::withMessages(['session' => 'The organiser records the outcome of this session.']);
            }
            $session->forceFill(['status' => $outcome === 'completed' ? Session::COMPLETED : Session::MISSED, 'outcome_by' => $user->id, 'outcome_at' => now()])->save();
            $this->work->sessionEvent($session, $user, $outcome);

            return $session;
        });
    }

    public function dispute(User $user, string $sessionId, string $note): Session
    {
        return DB::transaction(function () use ($user, $sessionId, $note) {
            $session = $this->session($user, $sessionId, true);
            if (in_array($session->kind, Session::MANY, true) || ! in_array($session->status, [Session::COMPLETED, Session::MISSED], true) || $session->outcome_by === $user->id
                || $session->outcome_at === null || $session->outcome_at->lt(now()->subDays(Session::DISPUTE_DAYS))) {
                throw ValidationException::withMessages(['session' => 'Only the other person can dispute the outcome, within '.Session::DISPUTE_DAYS.' days.']);
            }
            $session->forceFill(['status' => Session::DISPUTED, 'disputed_by' => $user->id, 'dispute_note' => $note, 'disputed_at' => now()])->save();
            $this->work->sessionEvent($session, $user, 'disputed');

            return $session;
        });
    }

    /** The organiser adds, replaces or removes the meeting link (L2). History records only that it changed. */
    public function setLink(User $user, string $sessionId, ?string $link): Session
    {
        return DB::transaction(function () use ($user, $sessionId, $link) {
            $session = $this->session($user, $sessionId, true);
            if ($session->organiser_id !== $user->id) {
                throw ValidationException::withMessages(['meeting_link' => 'Only the mentor who organises the session adds the meeting link.']);
            }
            if (! $session->isUpcoming()) {
                throw ValidationException::withMessages(['meeting_link' => 'The link can be changed only before the session ends.']);
            }
            $link = $link === null ? null : trim($link);
            $provider = $link ? $this->work->provider($link) : null;
            $event = $link === null || $link === '' ? 'link_removed' : ($session->meeting_link === null ? 'link_added' : 'link_changed');
            $session->forceFill(['meeting_link' => $link ?: null, 'meeting_provider_id' => $provider?->id])->save();
            $this->work->sessionEvent($session, $user, $event);

            return $session;
        });
    }

    /**
     * Upcoming sessions of a mentorship are cancelled when it ends (by either person, a block, role loss or a
     * deleted account). Those listed in $tell are told only that the session was cancelled.
     *
     * @param  list<string>  $tell
     */
    public function cancelForMentorship(Mentorship $mentorship, ?User $actor, array $tell): void
    {
        $cancelled = [];
        foreach (Session::where('mentorship_id', $mentorship->id)->upcoming()->lockForUpdate()->get() as $session) {
            $this->cancelRow($session, $actor, 'mentorship_ended', null);
            $this->work->sessionEvent($session, $actor, 'cancelled_mentorship_ended');
            $cancelled[] = $session;
        }
        // The mentee also leaves the mentor's upcoming group sessions (L8); nobody else is told.
        if ($mentorship->mentor_id !== null && $mentorship->mentee_id !== null) {
            $groups = Session::where('kind', Session::GROUP)->where('organiser_id', $mentorship->mentor_id)->upcoming()->pluck('id');
            foreach (Participant::whereIn('session_id', $groups)->where('user_id', $mentorship->mentee_id)->where('response', '<>', 'removed')->get() as $p) {
                $p->forceFill(['response' => 'removed'])->save();
                $this->work->sessionEvent(Session::findOrFail($p->session_id), $actor, 'participant_removed');
            }
        }
        DB::afterCommit(function () use ($cancelled, $tell) {
            foreach ($cancelled as $session) {
                foreach (User::whereIn('id', $tell)->get() as $person) {
                    $this->notices->session($session, 'cancelled', null, $person);
                }
            }
        });
    }

    /**
     * The scheduled job (M7.5a §4.4): proposals not confirmed before their start lapse; reschedule requests
     * whose times have passed lapse back to the scheduled time; one reminder about 24 hours before each
     * scheduled session (L7). Returns [lapsed, reminders].
     *
     * @return array{0: int, 1: int}
     */
    public function tick(): array
    {
        $lapsed = 0;
        foreach (Session::where('status', Session::PROPOSED)->where('starts_at', '<=', now())->pluck('id') as $id) {
            $session = DB::transaction(function () use ($id) {
                $session = Session::whereKey($id)->where('status', Session::PROPOSED)->lockForUpdate()->first();
                if ($session === null) {
                    return null;
                }
                $this->cancelRow($session, null, 'not_confirmed', null);
                $this->work->sessionEvent($session, null, 'not_confirmed');

                return $session;
            });
            if ($session !== null) {
                $lapsed++;
                if ($proposer = User::find($session->proposed_by)) {
                    $this->notices->session($session, 'declined', null, $proposer, 'The time was not confirmed before it began.');
                }
            }
        }
        foreach (Session::where('status', Session::RESCHEDULE_REQUESTED)->where(fn ($q) => $q->where('reschedule_starts_at', '<=', now())->orWhere('starts_at', '<=', now()))->pluck('id') as $id) {
            DB::transaction(function () use ($id, &$lapsed) {
                $session = Session::whereKey($id)->where('status', Session::RESCHEDULE_REQUESTED)->lockForUpdate()->first();
                if ($session !== null) {
                    $session->forceFill(['status' => Session::SCHEDULED, 'reschedule_starts_at' => null, 'reschedule_duration' => null, 'reschedule_by' => null])->save();
                    $this->work->sessionEvent($session, null, 'reschedule_lapsed');
                    $lapsed++;
                }
            });
        }

        $reminders = 0;
        $due = Participant::with('user')->where('response', 'accepted')->whereNull('reminded_at')->whereNotNull('user_id')
            ->whereIn('session_id', Session::where('status', Session::SCHEDULED)->where('starts_at', '>', now())->where('starts_at', '<=', now()->addDay())->select('id'))->get();
        foreach ($due as $participant) {
            $claimed = Participant::whereKey($participant->id)->whereNull('reminded_at')->update(['reminded_at' => now(), 'updated_at' => now()]);
            if ($claimed === 1 && $participant->user !== null) {
                $this->notices->reminder(Session::findOrFail($participant->session_id), $participant->user);
                $reminders++;
            }
        }

        return [$lapsed, $reminders];
    }

    /** What the viewer may do with a session now. @return list<string> */
    public static function allowed(Session $session, ?Mentorship $mentorship, string $viewerId, ?string $response = null): array
    {
        $future = $session->starts_at->isFuture();
        $ended = ! $session->ends_at->isFuture();
        $s = $session->status;
        if (in_array($session->kind, Session::MANY, true)) {
            $organiser = $session->organiser_id === $viewerId;
            $open = in_array($s, Session::UPCOMING, true);

            return array_values(array_filter([
                ! $organiser && $open && $future && $response === 'invited' ? 'accept' : null,
                ! $organiser && $open && $future && in_array($response, ['invited', 'accepted'], true) ? 'decline' : null,
                $organiser && $open && $future ? 'cancel' : null,
                $organiser && $s === Session::SCHEDULED && $ended ? 'outcome' : null,
                $organiser && $session->isUpcoming() ? 'link' : null,
            ]));
        }
        $active = $mentorship !== null && $mentorship->status === Mentorship::ACTIVE;

        return array_values(array_filter([
            $s === Session::PROPOSED && $future && $session->proposed_by !== $viewerId && $active ? 'confirm' : null,
            $s === Session::PROPOSED && $future && $session->proposed_by !== $viewerId ? 'decline' : null,
            $s === Session::SCHEDULED && $future && $active ? 'reschedule' : null,
            $s === Session::RESCHEDULE_REQUESTED && $session->reschedule_by !== $viewerId && $active ? 'accept-reschedule' : null,
            $s === Session::RESCHEDULE_REQUESTED ? 'decline-reschedule' : null,
            in_array($s, Session::UPCOMING, true) && $future ? 'cancel' : null,
            $s === Session::SCHEDULED && $ended ? 'outcome' : null,
            in_array($s, [Session::COMPLETED, Session::MISSED], true) && $session->outcome_by !== $viewerId && $session->outcome_at?->gte(now()->subDays(Session::DISPUTE_DAYS)) ? 'dispute' : null,
            $session->organiser_id === $viewerId && $session->isUpcoming() ? 'link' : null,
        ]));
    }

    private function activeMentorship(User $user, string $mentorshipId): Mentorship
    {
        $mentorship = $this->work->openMentorship($user, $mentorshipId, true);
        $this->requireActive($mentorship);

        return $mentorship;
    }

    private function requireActive(Mentorship $mentorship): void
    {
        if ($mentorship->status !== Mentorship::ACTIVE) {
            throw ValidationException::withMessages(['mentorship' => 'This mentorship is paused. Resume it to arrange sessions.']);
        }
    }

    /** Both people's rows, locked in a fixed order so that two bookings can never interleave. */
    private function lockPeople(Mentorship $mentorship): void
    {
        $ids = array_filter([$mentorship->mentor_id, $mentorship->mentee_id]);
        sort($ids);
        User::whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get(['id']);
    }

    private function checkUpcomingLimit(Mentorship $mentorship): void
    {
        if (Session::where('mentorship_id', $mentorship->id)->upcoming()->count() >= Session::MAX_UPCOMING) {
            throw ValidationException::withMessages(['starts_at' => 'A mentorship can have at most '.Session::MAX_UPCOMING.' upcoming sessions.']);
        }
    }

    public function checkedStart(string $value, string $field): CarbonImmutable
    {
        $start = CarbonImmutable::parse($value)->setTimezone('UTC')->startOfMinute();
        if ($start->lt(CarbonImmutable::now()->addHours(Session::MIN_HOURS_AHEAD)) || $start->gt(CarbonImmutable::now()->addDays(Session::MAX_DAYS_AHEAD))) {
            throw ValidationException::withMessages([$field => 'Choose a time from '.Session::MIN_HOURS_AHEAD.' hours to '.Session::MAX_DAYS_AHEAD.' days ahead.']);
        }

        return $start;
    }

    /** @return array{0: Session, 1: Mentorship} */
    private function lockedOneToOne(User $user, string $sessionId, string $status): array
    {
        $session = $this->session($user, $sessionId, true);
        $mentorship = $session->mentorship_id ? Mentorship::whereKey($session->mentorship_id)->lockForUpdate()->first() : null;
        if ($session->status !== $status || $mentorship === null || ! $mentorship->isOpen()) {
            throw ValidationException::withMessages(['session' => 'This session cannot be changed in this way now.']);
        }
        $this->lockPeople($mentorship);

        return [$session, $mentorship];
    }

    /** @param array{title?: ?string, objectives?: ?string} $data */
    private function create(Mentorship $mentorship, User $actor, CarbonImmutable $start, int $minutes, array $data, string $status, bool $booked): Session
    {
        $session = Session::create([
            'mentorship_id' => $mentorship->id, 'kind' => 'one_to_one', 'organiser_id' => $mentorship->mentor_id,
            'title' => trim((string) ($data['title'] ?? '')) ?: self::DEFAULT_TITLE, 'objectives' => trim((string) ($data['objectives'] ?? '')) ?: null,
            'starts_at' => $start, 'duration_minutes' => $minutes, 'ends_at' => $start->addMinutes($minutes), 'status' => $status,
            'booked' => $booked, 'proposed_by' => $actor->id,
        ]);
        foreach ([$mentorship->mentor_id => Participant::ORGANISER, $mentorship->mentee_id => Participant::PARTICIPANT] as $userId => $role) {
            Participant::create(['session_id' => $session->id, 'user_id' => $userId, 'role' => $role,
                'response' => $status === Session::SCHEDULED || $userId === $actor->id ? 'accepted' : 'invited']);
        }

        return $session;
    }

    private function cancelRow(Session $session, ?User $actor, string $kind, ?string $reason): void
    {
        $session->forceFill([
            'status' => Session::CANCELLED, 'cancel_kind' => $kind, 'cancelled_by' => $actor?->id, 'cancel_reason' => $reason ?: null, 'cancelled_at' => now(),
            'cancelled_late' => $kind === 'cancelled' && $session->starts_at->lt(now()->addHours(Session::LATE_CANCEL_HOURS)),
            'reschedule_starts_at' => null, 'reschedule_duration' => null, 'reschedule_by' => null,
        ])->save();
    }

    /** Everyone else in the session is told (after the transaction). */
    private function tell(Session $session, string $what, User $actor, ?string $note = null): void
    {
        $others = User::whereIn('id', Participant::where('session_id', $session->id)->where('user_id', '<>', $actor->id)->whereIn('response', ['invited', 'accepted'])->select('user_id'))->get();
        foreach ($others as $person) {
            $this->notices->session($session, $what, $actor, $person, $note);
        }
    }
}
