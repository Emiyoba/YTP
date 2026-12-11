<?php

namespace App\Modules\Mentorship\Services;

use App\Models\User;
use App\Modules\Mentorship\Models\MentorshipBlock;
use App\Modules\Mentorship\Models\MentorshipProgramme as Programme;
use App\Modules\Mentorship\Models\MentorshipProgrammeMember as Member;
use App\Modules\Mentorship\Models\MentorshipProgrammeMentor as ProgrammeMentor;
use App\Modules\Mentorship\Models\MentorshipSession as Session;
use App\Modules\Mentorship\Models\MentorshipSessionParticipant as Participant;
use App\Modules\Opportunities\Models\OrganisationMember;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Programme sessions (M7.7b, P11, D-179): a manager or a programme mentor organises an online session for the
 * programme, inviting all participants or a chosen set, and the programme mentors if they choose; at most 50
 * people. Each invitee accepts or declines; only those who accepted see the link (§4.4). Participants see the
 * organiser and the number attending, never each other's names (WorkPresenter::sessionDetail). Reminders, the
 * calendar file, the agenda and shared notes work as for group sessions. A participant or mentor who leaves the
 * programme leaves its upcoming sessions; completing the programme cancels them (`programme_ended`).
 */
class ProgrammeSessions
{
    public function __construct(
        private readonly Programmes $programmes,
        private readonly Sessions $sessions,
        private readonly FreeTimes $free,
        private readonly MentorshipWork $work,
        private readonly WorkNotices $notices,
    ) {}

    /** The programme a manager organises for (404 when not visible, 403 when not managed). */
    public function forManager(OrganisationMember $actor, string $programmeId): Programme
    {
        return $this->programmes->managed($actor, $programmeId, false);
    }

    /** The programme a mentor holds an active place in, or 404. */
    public function forMentor(User $mentor, string $programmeId): Programme
    {
        $programme = Programme::whereKey($programmeId)
            ->whereIn('id', ProgrammeMentor::where('user_id', $mentor->id)->where('status', ProgrammeMentor::ACTIVE)->select('programme_id'))->first();
        abort_if($programme === null, 404);

        return $programme;
    }

    /**
     * People the organiser may invite: participants taking part (waiting, offered or matched) and the active
     * programme mentors, never the organiser, nor anyone with a block between them and the organiser.
     *
     * @return array{participants: Collection<int, array{user_id: string, name: string, member_id: string}>, mentors: Collection<int, array{user_id: string, name: string}>}
     */
    public function invitable(Programme $programme, User $organiser): array
    {
        $hidden = MentorshipBlock::hiddenFrom($organiser->id);
        $participants = Member::with('mentee:id,first_name,last_name')->where('programme_id', $programme->id)->whereIn('status', Member::OPEN)
            ->where('mentee_id', '<>', $organiser->id)->whereNotIn('mentee_id', $hidden)->orderBy('joined_at')->limit(500)->get()
            ->filter(fn (Member $m) => $m->mentee !== null)
            ->map(fn (Member $m) => ['user_id' => $m->mentee_id, 'name' => $m->mentee->full_name, 'member_id' => $m->id])->values();
        $mentors = ProgrammeMentor::with('user:id,first_name,last_name')->where('programme_id', $programme->id)->where('status', ProgrammeMentor::ACTIVE)
            ->where('user_id', '<>', $organiser->id)->whereNotIn('user_id', $hidden)->get()
            ->filter(fn (ProgrammeMentor $r) => $r->user !== null)
            ->map(fn (ProgrammeMentor $r) => ['user_id' => $r->user_id, 'name' => $r->user->full_name])->values();

        return ['participants' => $participants, 'mentors' => $mentors];
    }

    /**
     * @param  array{starts_at: string, duration_minutes: int, title: string, objectives?: ?string, audience: string, member_ids?: list<string>, include_mentors?: bool}  $data
     * @return array{0: Session, 1: ?string}
     */
    public function create(User $organiser, Programme $programme, array $data): array
    {
        [$session, $invitees] = DB::transaction(function () use ($organiser, $programme, $data) {
            User::whereKey($organiser->id)->lockForUpdate()->first(['id']);
            $programme = Programme::whereKey($programme->id)->lockForUpdate()->firstOrFail();
            if ($programme->status !== Programme::ACTIVE) {
                throw ValidationException::withMessages(['starts_at' => 'Programme sessions can be arranged while the programme is active.']);
            }
            if (Session::where('programme_id', $programme->id)->upcoming()->count() >= Session::PROGRAMME_MAX_UPCOMING) {
                throw ValidationException::withMessages(['starts_at' => 'A programme can have at most '.Session::PROGRAMME_MAX_UPCOMING.' upcoming sessions.']);
            }
            $options = $this->invitable($programme, $organiser);
            $participants = $data['audience'] === 'all' ? $options['participants']
                : $options['participants']->whereIn('member_id', array_values(array_unique($data['member_ids'] ?? [])))->values();
            if ($data['audience'] !== 'all' && $participants->count() !== count(array_unique($data['member_ids'] ?? []))) {
                throw ValidationException::withMessages(['member_ids' => 'Choose only participants who are taking part in the programme.']);
            }
            if ($participants->isEmpty()) {
                throw ValidationException::withMessages(['member_ids' => 'Invite at least one participant.']);
            }
            $people = $participants->pluck('user_id')->merge(($data['include_mentors'] ?? false) ? $options['mentors']->pluck('user_id') : [])->unique()->values()->all();
            if (count($people) + 1 > Session::PROGRAMME_MAX) {
                throw ValidationException::withMessages(['member_ids' => 'A programme session can have at most '.Session::PROGRAMME_MAX.' people, you included. Choose fewer participants.']);
            }
            $start = $this->sessions->checkedStart($data['starts_at'], 'starts_at');
            $minutes = (int) $data['duration_minutes'];
            if ($this->free->clash([$organiser->id], $start, $start->addMinutes($minutes), fixedOnly: true)) {
                throw ValidationException::withMessages(['starts_at' => 'You already have a session at that time.']);
            }
            $session = Session::create([
                'mentorship_id' => null, 'programme_id' => $programme->id, 'kind' => Session::PROGRAMME, 'organiser_id' => $organiser->id,
                'title' => trim($data['title']), 'objectives' => trim((string) ($data['objectives'] ?? '')) ?: null, 'starts_at' => $start,
                'duration_minutes' => $minutes, 'ends_at' => $start->addMinutes($minutes), 'status' => Session::SCHEDULED, 'booked' => false,
                'proposed_by' => $organiser->id,
            ]);
            Participant::create(['session_id' => $session->id, 'user_id' => $organiser->id, 'role' => Participant::ORGANISER, 'response' => 'accepted']);
            foreach ($people as $userId) {
                Participant::create(['session_id' => $session->id, 'user_id' => $userId, 'role' => Participant::PARTICIPANT, 'response' => 'invited']);
            }
            $this->work->sessionEvent($session, $organiser, 'programme_created', count($people).' invited');
            $this->programmes->event($programme, 'session', $session->id, null, Session::SCHEDULED, 'session_arranged', $organiser);

            return [$session, $people];
        });
        foreach (User::whereIn('id', $invitees)->get() as $person) {
            $this->notices->session($session, 'programme_invited', $organiser, $person);
        }

        return [$session, $this->work->onlineOnlyWarning($data['title'], $data['objectives'] ?? null)];
    }

    /** @return Collection<int, Session> the programme's sessions, newest first */
    public function forProgramme(Programme $programme): Collection
    {
        return Session::where('programme_id', $programme->id)->where('starts_at', '>', now()->subDays(90))->orderByDesc('starts_at')->limit(50)->get();
    }

    /** A person leaves the programme (or their mentor place ends): they leave its upcoming sessions; nobody is told. */
    public function removePerson(Programme $programme, string $userId, ?User $actor): void
    {
        $upcoming = Session::where('programme_id', $programme->id)->upcoming()->where('organiser_id', '<>', $userId)->pluck('id');
        foreach (Participant::whereIn('session_id', $upcoming)->where('user_id', $userId)->where('response', '<>', 'removed')->lockForUpdate()->get() as $p) {
            $p->forceFill(['response' => 'removed'])->save();
            $this->work->sessionEvent(Session::findOrFail($p->session_id), $actor, 'participant_removed');
        }
        // Sessions they organised are cancelled for everyone who was invited.
        $this->cancel(Session::where('programme_id', $programme->id)->where('organiser_id', $userId)->upcoming()->lockForUpdate()->get(), $actor, 'cancelled');
    }

    /** The programme completed or closed: its upcoming sessions are cancelled (`programme_ended`). */
    public function cancelForProgramme(Programme $programme, ?User $actor): void
    {
        $this->cancel(Session::where('programme_id', $programme->id)->upcoming()->lockForUpdate()->get(), $actor, 'programme_ended');
    }

    /** Before an account is deleted: programme sessions it organises are cancelled for the invitees. */
    public function cancelForOrganiser(string $userId, ?User $actor): void
    {
        $this->cancel(Session::where('kind', Session::PROGRAMME)->where('organiser_id', $userId)->upcoming()->lockForUpdate()->get(), $actor, 'cancelled');
    }

    /** @param Collection<int, Session> $sessions */
    private function cancel(Collection $sessions, ?User $actor, string $kind): void
    {
        $told = [];
        foreach ($sessions as $session) {
            $session->forceFill(['status' => Session::CANCELLED, 'cancel_kind' => $kind, 'cancelled_by' => $actor?->id, 'cancelled_at' => now(),
                'reschedule_starts_at' => null, 'reschedule_duration' => null, 'reschedule_by' => null])->save();
            $this->work->sessionEvent($session, $actor, $kind === 'programme_ended' ? 'cancelled_programme_ended' : 'cancelled');
            $told[] = [$session, Participant::where('session_id', $session->id)->whereIn('response', ['invited', 'accepted'])
                ->where('user_id', '<>', $session->organiser_id)->whereNotNull('user_id')->pluck('user_id')->all()];
        }
        DB::afterCommit(function () use ($told) {
            foreach ($told as [$session, $ids]) {
                foreach (User::whereIn('id', $ids)->get() as $person) {
                    $this->notices->session($session, 'cancelled', null, $person);
                }
            }
        });
    }
}
