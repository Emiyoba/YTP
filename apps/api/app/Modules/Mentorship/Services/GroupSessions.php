<?php

namespace App\Modules\Mentorship\Services;

use App\Models\User;
use App\Modules\Mentorship\Models\Mentorship;
use App\Modules\Mentorship\Models\MentorshipBlock;
use App\Modules\Mentorship\Models\MentorshipSession as Session;
use App\Modules\Mentorship\Models\MentorshipSessionParticipant as Participant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Group sessions (L8, H19, D-161): a mentor invites 2 to 20 of their own active mentees to one online
 * session. Each invitee accepts or declines; only those who accepted see the link. Participants see each
 * other's names, never contact details. Programme-wide sessions come in M7.7.
 */
class GroupSessions
{
    public function __construct(
        private readonly MentorshipWork $work,
        private readonly Sessions $sessions,
        private readonly FreeTimes $free,
        private readonly WorkNotices $notices,
    ) {}

    /** @param array{mentorship_ids: list<string>, starts_at: string, duration_minutes: int, title: string, objectives?: ?string} $data @return array{0: Session, 1: ?string} */
    public function create(User $mentor, array $data): array
    {
        [$session, $invitees] = DB::transaction(function () use ($mentor, $data) {
            User::whereKey($mentor->id)->lockForUpdate()->first(['id']);
            $ids = array_values(array_unique($data['mentorship_ids']));
            $mentorships = Mentorship::whereIn('id', $ids)->where('mentor_id', $mentor->id)->where('status', Mentorship::ACTIVE)->whereNotNull('mentee_id')->get();
            if ($mentorships->count() !== count($ids)) {
                throw ValidationException::withMessages(['mentorship_ids' => 'Choose only mentees in your active mentorships.']);
            }
            if (count($ids) < Session::GROUP_MIN || count($ids) > Session::GROUP_MAX) {
                throw ValidationException::withMessages(['mentorship_ids' => 'Invite from '.Session::GROUP_MIN.' to '.Session::GROUP_MAX.' of your mentees.']);
            }
            $menteeIds = $mentorships->pluck('mentee_id')->all();
            if ($mentorships->contains(fn (Mentorship $m) => MentorshipBlock::between($mentor->id, $m->mentee_id))) {
                throw ValidationException::withMessages(['mentorship_ids' => 'Choose only mentees in your active mentorships.']);
            }
            if (Session::where('kind', Session::GROUP)->where('organiser_id', $mentor->id)->upcoming()->count() >= Session::GROUP_MAX_UPCOMING) {
                throw ValidationException::withMessages(['starts_at' => 'You can have at most '.Session::GROUP_MAX_UPCOMING.' upcoming group sessions.']);
            }
            $start = $this->sessions->checkedStart($data['starts_at'], 'starts_at');
            $minutes = (int) $data['duration_minutes'];
            if ($this->free->clash([$mentor->id], $start, $start->addMinutes($minutes), fixedOnly: true)) {
                throw ValidationException::withMessages(['starts_at' => 'You already have a session at that time.']);
            }
            $session = Session::create([
                'mentorship_id' => null, 'kind' => Session::GROUP, 'organiser_id' => $mentor->id, 'title' => trim($data['title']),
                'objectives' => trim((string) ($data['objectives'] ?? '')) ?: null, 'starts_at' => $start, 'duration_minutes' => $minutes,
                'ends_at' => $start->addMinutes($minutes), 'status' => Session::SCHEDULED, 'booked' => false, 'proposed_by' => $mentor->id,
            ]);
            Participant::create(['session_id' => $session->id, 'user_id' => $mentor->id, 'role' => Participant::ORGANISER, 'response' => 'accepted']);
            foreach ($menteeIds as $menteeId) {
                Participant::create(['session_id' => $session->id, 'user_id' => $menteeId, 'role' => Participant::PARTICIPANT, 'response' => 'invited']);
            }
            $this->work->sessionEvent($session, $mentor, 'group_created', count($menteeIds).' invited');

            return [$session, $menteeIds];
        });
        foreach (User::whereIn('id', $invitees)->get() as $person) {
            $this->notices->session($session, 'group_invited', $mentor, $person);
        }

        return [$session, $this->work->onlineOnlyWarning($data['title'], $data['objectives'] ?? null)];
    }

    /** An invitee accepts or declines; an accepted participant may later decline. */
    public function respond(User $user, string $sessionId, bool $accept): Session
    {
        return DB::transaction(function () use ($user, $sessionId, $accept) {
            $session = $this->sessions->session($user, $sessionId, true);
            $mine = Participant::where('session_id', $session->id)->where('user_id', $user->id)->lockForUpdate()->first();
            if (! in_array($session->kind, Session::MANY, true) || $session->organiser_id === $user->id || ! in_array($session->status, Session::UPCOMING, true)
                || ! $session->starts_at->isFuture() || ! in_array($mine?->response, $accept ? ['invited'] : ['invited', 'accepted'], true)) {
                throw ValidationException::withMessages(['session' => 'This invitation cannot be answered now.']);
            }
            if ($accept && $this->free->clash([$user->id], CarbonImmutable::instance($session->starts_at), CarbonImmutable::instance($session->ends_at), $session->id, true)) {
                throw ValidationException::withMessages(['session' => 'You already have a session at that time.']);
            }
            $mine->forceFill(['response' => $accept ? 'accepted' : 'declined'])->save();
            $this->work->sessionEvent($session, $user, $accept ? 'group_accepted' : 'group_declined');

            return $session;
        });
    }

    /** The group sessions the user organises or is invited to, newest first (removed participants excluded). @return Collection<int, Session> */
    public function forUser(User $user): Collection
    {
        return Session::whereIn('kind', Session::MANY)
            ->whereIn('id', Participant::where('user_id', $user->id)->where('response', '<>', 'removed')->select('session_id'))
            ->where('starts_at', '>', now()->subDays(60))->orderByDesc('starts_at')->limit(50)->get();
    }
}
