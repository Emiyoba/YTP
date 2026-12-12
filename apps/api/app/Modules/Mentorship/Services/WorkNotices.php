<?php

namespace App\Modules\Mentorship\Services;

use App\Models\User;
use App\Modules\Mentorship\Models\Mentorship;
use App\Modules\Mentorship\Models\MentorshipMilestone;
use App\Modules\Mentorship\Models\MentorshipSession;
use App\Modules\Mentorship\Notifications\MentorshipNotice;
use Carbon\CarbonInterface;

/**
 * Notices while working together (M7.5a, L7, D-161), in the mentorship notification list and by email since
 * M7.8a (D-189). Never the meeting link: emails say "open YTP to see the link" (M7_PLAN §4.4). Times are
 * written in the recipient's own time zone, with the zone named (H20).
 */
class WorkNotices
{
    public function paused(Mentorship $mentorship, User $actor, User $other, bool $resumed): void
    {
        $line = $resumed
            ? "{$actor->full_name} has resumed your mentorship. You can book and propose sessions again."
            : "{$actor->full_name} has paused your mentorship. Sessions already arranged stay unless one of you cancels them; nothing new can be booked until it is resumed.";
        $this->send($other, $resumed ? 'mentorship_resumed' : 'mentorship_paused', $resumed ? 'Your mentorship has resumed' : 'Your mentorship is paused', [$line],
            $this->mentorshipPath($mentorship));
    }

    public function agreementProposed(Mentorship $mentorship, User $actor, User $other, int $version): void
    {
        $this->send($other, 'mentorship_agreement_proposed', 'A mentorship agreement is waiting for you', [
            "{$actor->full_name} has proposed ".($version === 1 ? 'the agreement for your mentorship' : "a new version of your mentorship agreement (version {$version})")
                .'. Open YTP to read it, then accept it or ask for changes.',
        ], $this->mentorshipPath($mentorship));
    }

    public function agreementAnswered(Mentorship $mentorship, User $actor, User $other, bool $accepted): void
    {
        $this->send($other, $accepted ? 'mentorship_agreement_accepted' : 'mentorship_agreement_changes', $accepted ? 'Your mentorship agreement was accepted' : 'Changes asked to your mentorship agreement', [
            $accepted ? "{$actor->full_name} has accepted the mentorship agreement." : "{$actor->full_name} has asked for changes to the proposed mentorship agreement. Open YTP to see the comment.",
        ], $this->mentorshipPath($mentorship));
    }

    /** M7.6a (N11): one email when something is shared; no file and no link, only "open YTP". */
    public function materialShared(Mentorship $mentorship, string $title, User $mentor, User $mentee): void
    {
        $this->send($mentee, 'mentorship_material_shared', 'Your mentor shared something with you', [
            "{$mentor->full_name} has shared \"{$title}\" with you. Open YTP to see it in your mentorship.",
        ], $this->mentorshipPath($mentorship));
    }

    /** N11 (M7.6b): one email when a module is assigned. */
    public function moduleAssigned(Mentorship $mentorship, string $title, User $mentor, User $mentee): void
    {
        $this->send($mentee, 'mentorship_module_assigned', 'Your mentor assigned you a module', [
            "{$mentor->full_name} has assigned you the module \"{$title}\". Open YTP to work through it in your mentorship.",
        ], $this->mentorshipPath($mentorship));
    }

    public function milestoneWaiting(Mentorship $mentorship, MentorshipMilestone $milestone, User $mentor, User $mentee): void
    {
        $this->send($mentee, 'mentorship_milestone_confirm', 'Please confirm a milestone', [
            "{$mentor->full_name} has marked the milestone \"{$milestone->title}\" as done. It counts as achieved only when you confirm it; you can also return it with a comment.",
        ], $this->mentorshipPath($mentorship));
    }

    public function milestoneAchievedByMentee(Mentorship $mentorship, MentorshipMilestone $milestone, User $mentee, User $mentor): void
    {
        $this->send($mentor, 'mentorship_milestone_achieved', 'A milestone was achieved', [
            "{$mentee->full_name} has marked the milestone \"{$milestone->title}\" as done, so it is achieved. You can acknowledge it in YTP.",
        ], $this->mentorshipPath($mentorship));
    }

    /** $what: booked, proposed, confirmed, declined, reschedule_requested, rescheduled, reschedule_declined, cancelled. */
    public function session(MentorshipSession $session, string $what, ?User $actor, User $recipient, ?string $note = null): void
    {
        $who = $actor?->full_name ?? 'The other person';
        $when = $this->when($what === 'reschedule_requested' ? $session->reschedule_starts_at : $session->starts_at, $recipient);
        [$subject, $line] = match ($what) {
            'booked' => ['A mentorship session was booked', "{$who} has booked a mentorship session on {$when}."],
            'group_invited' => ['You are invited to a group mentorship session', "{$who} has invited you to the group session \"{$session->title}\" on {$when}. Accept or decline it in YTP."],
            'programme_invited' => ['You are invited to a programme session', "{$who} has invited you to the programme session \"{$session->title}\" on {$when}. Accept or decline it in YTP. Other participants do not see your name."],
            'proposed' => ['A mentorship session is proposed', "{$who} has proposed a mentorship session on {$when}. Confirm or decline it in YTP."],
            'confirmed' => ['Your mentorship session is confirmed', "{$who} has confirmed the mentorship session on {$when}."],
            'declined' => ['A proposed session was declined', "{$who} has declined the mentorship session proposed for {$when}."],
            'reschedule_requested' => ['A new time is proposed for your session', "{$who} has asked to move \"{$session->title}\" to {$when}. Accept or decline the new time in YTP."],
            'rescheduled' => ['Your mentorship session has moved', "\"{$session->title}\" has moved to {$when}."],
            'reschedule_declined' => ['Your session stays at its time', "{$who} has declined the new time; \"{$session->title}\" stays on {$when}."],
            default => ['A mentorship session was cancelled', "The mentorship session \"{$session->title}\" on {$when} has been cancelled."],
        };
        $lines = [$line];
        if ($note !== null && $note !== '') {
            $lines[] = "Their note: {$note}";
        }
        if (in_array($what, ['booked', 'confirmed', 'rescheduled'], true)) {
            $lines[] = 'Open YTP to see the meeting link. Sessions are online only.';
        }
        $this->send($recipient, "mentorship_session_{$what}", $subject, $lines, $this->sessionPath($session));
    }

    public function reminder(MentorshipSession $session, User $recipient): void
    {
        $this->send($recipient, 'mentorship_session_reminder', 'Your mentorship session is tomorrow', [
            "Reminder: \"{$session->title}\" is on {$this->when($session->starts_at, $recipient)}.",
            'Open YTP to see the meeting link. Sessions are online only.',
        ], $this->sessionPath($session), ['session_id' => $session->id]);
    }

    public function when(?CarbonInterface $at, User $recipient): string
    {
        if ($at === null) {
            return 'a new time';
        }
        $zone = $recipient->time_zone ?: 'Africa/Lusaka';

        return $at->copy()->setTimezone($zone)->format('l j F Y \a\t H:i').' ('.str_replace('_', ' ', $zone).')';
    }

    private function mentorshipPath(Mentorship $mentorship): string
    {
        return "/app/mentorship/m/{$mentorship->id}";
    }

    private function sessionPath(MentorshipSession $session): string
    {
        return "/app/mentorship/sessions/{$session->id}";
    }

    /**
     * @param  list<string>  $lines
     * @param  array<string, scalar>  $extra
     */
    private function send(User $recipient, string $kind, string $subject, array $lines, string $path, array $extra = []): void
    {
        $recipient->notify(MentorshipNotice::make($kind, $subject, $lines, $path, extra: $extra));
    }
}
