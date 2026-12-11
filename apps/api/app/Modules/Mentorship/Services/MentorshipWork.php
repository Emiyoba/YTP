<?php

namespace App\Modules\Mentorship\Services;

use App\Models\User;
use App\Modules\Audit\AuditLogger;
use App\Modules\Mentorship\Models\MeetingProvider;
use App\Modules\Mentorship\Models\Mentorship;
use App\Modules\Mentorship\Models\MentorshipEvent;
use App\Modules\Mentorship\Models\MentorshipMilestone;
use App\Modules\Mentorship\Models\MentorshipMilestoneEvent;
use App\Modules\Mentorship\Models\MentorshipSession;
use App\Modules\Mentorship\Models\MentorshipSessionEvent;
use Illuminate\Validation\ValidationException;

/**
 * Shared rules for working inside a mentorship (M7.5a, D-161): who may act, the history and audit rows each
 * change writes, the meeting-link allow-list (L2) and the online-only reminder (H8, M7_PLAN §4.4).
 */
class MentorshipWork
{
    /** Words that suggest meeting in person or sharing an address. A warning only, never a block (§4.4). */
    private const IN_PERSON = [
        'in person', 'in-person', 'face to face', 'face-to-face', 'meet up', 'meet-up', 'meetup', 'my house', 'my home', 'my place',
        'my office', 'my address', 'your address', 'home address', 'come to my', 'visit me', 'visit you', 'pick you up', 'physical meeting',
        'meet physically', 'meet at the', 'street', 'plot no', 'house no',
    ];

    /** Phrases that rule an in-person meeting out (the default ground rules use one); they never warn. */
    private const NEGATED = ['never arrange to meet in person', 'never meet in person', 'not meet in person', 'no in-person', 'no in person', 'never face to face'];

    public const ONLINE_ONLY = 'YTP mentorship is online only. Meet through the session link and never arrange to meet in person or share an address.';

    public function __construct(private readonly AuditLogger $audit) {}

    /** The mentorship, if the user is its mentor or mentee; otherwise 404. */
    public function mentorship(User $user, string $mentorshipId, bool $lock = false): Mentorship
    {
        $query = Mentorship::whereKey($mentorshipId)->where(fn ($q) => $q->where('mentor_id', $user->id)->orWhere('mentee_id', $user->id));
        $mentorship = ($lock ? $query->lockForUpdate() : $query)->first();
        abort_if($mentorship === null, 404);

        return $mentorship;
    }

    /** The mentorship, which must be open (active or paused) for changes. */
    public function openMentorship(User $user, string $mentorshipId, bool $lock = false): Mentorship
    {
        $mentorship = $this->mentorship($user, $mentorshipId, $lock);
        if (! $mentorship->isOpen()) {
            throw ValidationException::withMessages(['mentorship' => 'This mentorship has ended.']);
        }

        return $mentorship;
    }

    public function isMentor(Mentorship $mentorship, User $user): bool
    {
        return $mentorship->mentor_id === $user->id;
    }

    /** @param array<string, mixed> $metadata */
    public function mentorshipEvent(Mentorship $mentorship, ?User $actor, string $event, ?string $note = null, array $metadata = []): void
    {
        MentorshipEvent::create(['mentorship_id' => $mentorship->id, 'actor_id' => $actor?->id, 'event' => $event, 'note' => $note]);
        $this->audit->record("mentorship.mentorship.{$event}", $actor, $mentorship, metadata: ['mentorship_id' => $mentorship->id] + $metadata);
    }

    public function milestoneEvent(MentorshipMilestone $milestone, ?User $actor, string $event, ?string $from, ?string $comment = null): void
    {
        MentorshipMilestoneEvent::create(['milestone_id' => $milestone->id, 'actor_id' => $actor?->id, 'event' => $event, 'from_status' => $from,
            'to_status' => $milestone->status, 'comment' => $comment]);
        $this->audit->record("mentorship.milestone.{$event}", $actor, $milestone, $from ? ['status' => $from] : null, ['status' => $milestone->status], [
            'mentorship_id' => $milestone->mentorship_id, 'milestone_id' => $milestone->id,
        ]);
    }

    /** History never holds the meeting link (§4.4). */
    public function sessionEvent(MentorshipSession $session, ?User $actor, string $event, ?string $note = null): void
    {
        MentorshipSessionEvent::create(['session_id' => $session->id, 'actor_id' => $actor?->id, 'event' => $event, 'note' => $note]);
        $this->audit->record("mentorship.session.{$event}", $actor, $session, metadata: [
            'mentorship_id' => $session->mentorship_id, 'session_id' => $session->id, 'status' => $session->status,
        ]);
    }

    /** The provider a link belongs to, or a validation error (L2: `https` and a host on the active list). */
    public function provider(string $link, string $field = 'meeting_link'): MeetingProvider
    {
        $parts = parse_url(trim($link));
        $host = is_array($parts) ? ($parts['host'] ?? null) : null;
        if (! is_array($parts) || ($parts['scheme'] ?? '') !== 'https' || ! is_string($host) || isset($parts['user']) || isset($parts['pass'])) {
            throw ValidationException::withMessages([$field => 'Give the full meeting link, starting with https://.']);
        }
        $provider = MeetingProvider::where('active', true)->orderBy('position')->get()->first(fn (MeetingProvider $p) => $p->matches($host));
        if ($provider === null) {
            $names = MeetingProvider::where('active', true)->orderBy('position')->pluck('name')->implode(', ');
            throw ValidationException::withMessages([$field => "Use a link from one of the allowed meeting services: {$names}."]);
        }

        return $provider;
    }

    /** The online-only reminder when any text looks like an in-person arrangement, otherwise null. */
    public function onlineOnlyWarning(?string ...$texts): ?string
    {
        foreach ($texts as $text) {
            $lower = str_replace(self::NEGATED, ' ', mb_strtolower((string) $text));
            foreach (self::IN_PERSON as $phrase) {
                if ($lower !== '' && str_contains($lower, $phrase)) {
                    return self::ONLINE_ONLY;
                }
            }
        }

        return null;
    }
}
