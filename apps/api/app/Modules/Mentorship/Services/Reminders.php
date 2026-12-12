<?php

namespace App\Modules\Mentorship\Services;

use App\Models\User;
use App\Modules\Mentorship\Models\Mentorship;
use App\Modules\Mentorship\Models\MentorshipActionItem as ActionItem;
use App\Modules\Mentorship\Models\MentorshipAgreement as Agreement;
use App\Modules\Mentorship\Models\MentorshipMilestone as Milestone;
use App\Modules\Mentorship\Models\MentorshipNoticeFailure;
use App\Modules\Mentorship\Models\MentorshipProgrammeApplication as Application;
use App\Modules\Mentorship\Notifications\MentorshipNotice;
use Carbon\CarbonImmutable;

/**
 * The morning reminder round (M7.8a, M7_8_PLAN Q4 and §4.3, D-189), at 07:00 Africa/Lusaka. Each reminder is
 * sent once per person (a reminder key). Only active mentorships get reminders: paused, ended and blocked
 * ones get none. Reminders name only what the recipient already sees and lead into YTP.
 */
class Reminders
{
    public const ZONE = 'Africa/Lusaka';

    public const MILESTONE_SOON_DAYS = 3;

    public const CONFIRM_WAIT_DAYS = 7;

    public const ANSWER_WAIT_DAYS = 5;

    /** @return int the reminders sent */
    public function run(): int
    {
        $today = CarbonImmutable::now(self::ZONE)->startOfDay();
        MentorshipNoticeFailure::where('failed_at', '<', now()->subDays(MentorshipNoticeFailure::KEEP_DAYS))->delete();

        return $this->actionItems($today) + $this->milestones($today) + $this->confirmations() + $this->agreements() + $this->places();
    }

    private function actionItems(CarbonImmutable $today): int
    {
        $sent = 0;
        $items = ActionItem::with('mentorship.mentor', 'mentorship.mentee')->whereNull('done_at')->whereNotNull('due_on')
            ->where(fn ($q) => $q->whereDate('due_on', $today->addDay()->toDateString())->orWhereDate('due_on', '<', $today->toDateString()))
            ->whereHas('mentorship', fn ($q) => $q->where('status', Mentorship::ACTIVE))->limit(2000)->get();
        foreach ($items as $item) {
            $owner = $item->owner === 'mentor' ? $item->mentorship->mentor : $item->mentorship->mentee;
            $overdue = $item->due_on->toDateString() < $today->toDateString();
            $sent += $this->send($owner, $overdue ? 'mentorship_action_overdue' : 'mentorship_action_due',
                $overdue ? 'An action item is overdue' : 'An action item is due tomorrow',
                $overdue ? "Your action item \"{$item->title}\" was due on {$item->due_on->format('j F Y')}. Mark it done in YTP when it is."
                    : "Your action item \"{$item->title}\" is due tomorrow.",
                $item->mentorship, ($overdue ? 'action_overdue:' : 'action_due:').$item->id);
        }

        return $sent;
    }

    private function milestones(CarbonImmutable $today): int
    {
        $sent = 0;
        $soon = $today->addDays(self::MILESTONE_SOON_DAYS)->toDateString();
        $stones = Milestone::with('mentorship.mentor', 'mentorship.mentee')->whereIn('status', [Milestone::PLANNED, Milestone::IN_PROGRESS])->whereNotNull('due_on')
            ->where(fn ($q) => $q->whereDate('due_on', $soon)->orWhereDate('due_on', '<', $today->toDateString()))
            ->whereHas('mentorship', fn ($q) => $q->where('status', Mentorship::ACTIVE))->limit(2000)->get();
        foreach ($stones as $stone) {
            $overdue = $stone->due_on->toDateString() < $today->toDateString();
            foreach ([$stone->mentorship->mentor, $stone->mentorship->mentee] as $person) {
                $sent += $this->send($person, $overdue ? 'mentorship_milestone_overdue' : 'mentorship_milestone_due',
                    $overdue ? 'A milestone is overdue' : 'A milestone is due soon',
                    $overdue ? "The milestone \"{$stone->title}\" was due on {$stone->due_on->format('j F Y')}."
                        : "The milestone \"{$stone->title}\" is due on {$stone->due_on->format('j F Y')}.",
                    $stone->mentorship, ($overdue ? 'milestone_overdue:' : 'milestone_due:').$stone->id);
            }
        }

        return $sent;
    }

    /** H23: a milestone the mentor marked done waits for the mentee's confirmation. */
    private function confirmations(): int
    {
        $sent = 0;
        $stones = Milestone::with('mentorship.mentee')->where('status', Milestone::MARKED_DONE)->where('marked_done_at', '<=', now()->subDays(self::CONFIRM_WAIT_DAYS))
            ->whereHas('mentorship', fn ($q) => $q->where('status', Mentorship::ACTIVE)->whereColumn('mentorships.mentor_id', 'mentorship_milestones.marked_done_by'))->limit(2000)->get();
        foreach ($stones as $stone) {
            $sent += $this->send($stone->mentorship->mentee, 'mentorship_milestone_confirm_reminder', 'A milestone is waiting for you',
                "Your mentor marked \"{$stone->title}\" as done ".self::CONFIRM_WAIT_DAYS.' days ago. Confirm it, or return it with a comment, in YTP.',
                $stone->mentorship, 'milestone_confirm:'.$stone->id.':'.$stone->marked_done_at?->timestamp);
        }

        return $sent;
    }

    private function agreements(): int
    {
        $sent = 0;
        $open = Agreement::with('mentorship.mentor', 'mentorship.mentee')->where('status', Agreement::PROPOSED)->where('created_at', '<=', now()->subDays(self::ANSWER_WAIT_DAYS))
            ->whereHas('mentorship', fn ($q) => $q->where('status', Mentorship::ACTIVE))->limit(2000)->get();
        foreach ($open as $agreement) {
            $m = $agreement->mentorship;
            $waiting = $agreement->proposed_by === $m->mentor_id ? $m->mentee : $m->mentor;
            $sent += $this->send($waiting, 'mentorship_agreement_waiting', 'A mentorship agreement is waiting for you',
                'A proposed agreement has waited '.self::ANSWER_WAIT_DAYS.' days for your answer. Accept it or ask for changes in YTP.', $m, 'agreement_waiting:'.$agreement->id);
        }

        return $sent;
    }

    /** P5: a place to confirm (7 days), 5 days after it was offered. */
    private function places(): int
    {
        $sent = 0;
        $applications = Application::with('programme', 'applicant')->where('status', Application::ACCEPTED)->where('confirm_by', '>', now())
            ->where('confirm_by', '<=', now()->addDays(7 - self::ANSWER_WAIT_DAYS))->limit(2000)->get();
        foreach ($applications as $application) {
            $user = $application->applicant;
            $key = 'place_waiting:'.$application->id;
            if ($user === null || $this->already($user, $key)) {
                continue;
            }
            $user->notify(MentorshipNotice::make('programme_place_waiting', "Confirm your place in {$application->programme?->title}", [
                "You have a place in the programme \"{$application->programme?->title}\". Confirm it in YTP by {$application->confirm_by->setTimezone(self::ZONE)->format('j F Y')}, or it lapses.",
            ], '/app/mentorship', $key));
            $sent++;
        }

        return $sent;
    }

    private function send(?User $user, string $kind, string $subject, string $line, Mentorship $mentorship, string $key): int
    {
        if ($user === null || $this->already($user, $key)) {
            return 0;
        }
        $user->notify(MentorshipNotice::make($kind, $subject, [$line], "/app/mentorship/m/{$mentorship->id}", $key));

        return 1;
    }

    private function already(User $user, string $key): bool
    {
        return $user->notifications()->where('data->key', $key)->exists();
    }
}
