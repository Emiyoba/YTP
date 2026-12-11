<?php

namespace App\Modules\Mentorship\Services;

use App\Models\User;
use App\Modules\Mentorship\Models\Mentorship;
use App\Modules\Mentorship\Models\MentorshipProgramme as Programme;
use App\Modules\Mentorship\Models\MentorshipProgrammeApplication as Application;
use App\Modules\Mentorship\Models\MentorshipProgrammeMember as Member;
use App\Modules\Mentorship\Models\MentorshipProgrammeMentor as ProgrammeMentor;
use App\Modules\Opportunities\Notifications\OpportunityNotice;
use Illuminate\Support\Facades\Notification;

/**
 * Programme emails (M7.7a, P15, D-179), under the N11 pattern: each says what happened and "open YTP", with
 * no link to a file or meeting. Managers are not emailed about each application (the programme page shows
 * them); coordinators get the Employer workspace list when a participant waits for a mentor again.
 */
class ProgrammeNotices
{
    private const MENTEE_PATH = '/app/mentorship';

    private const MENTOR_PATH = '/app/mentor';

    public function __construct(private readonly OrganisationMentorship $organisations) {}

    public function applicationReceived(Application $application): void
    {
        $programme = $application->programme;
        $application->applicant?->notify($this->mail('programme_application_received', "Your application to {$programme->title}", [
            "{$programme->organisation->name} has your application to the programme \"{$programme->title}\".".($programme->admission === 'reviewed'
                ? ' They will accept or decline it; you will hear from YTP either way.' : ''),
        ]));
    }

    public function applicationAccepted(Application $application): void
    {
        $programme = $application->programme;
        $application->applicant?->notify($this->mail('programme_application_accepted', "Confirm your place in {$programme->title}", array_values(array_filter([
            "You have a place in the programme \"{$programme->title}\" by {$programme->organisation->name}. Confirm it in YTP within ".Application::CONFIRM_DAYS.' days, or it goes to someone else.',
            $application->decision_message ? "Their message: {$application->decision_message}" : null,
        ]))));
    }

    public function applicationDeclined(Application $application): void
    {
        $programme = $application->programme;
        $application->applicant?->notify($this->mail('programme_application_declined', "Your application to {$programme->title}", array_values(array_filter([
            "{$programme->organisation->name} has declined your application to the programme \"{$programme->title}\". You can apply to other programmes or ask a mentor directly.",
            $application->decision_message ? "Their message: {$application->decision_message}" : null,
        ]))));
    }

    public function mentorInvited(ProgrammeMentor $row): void
    {
        $programme = $row->programme;
        $row->user?->notify($this->mail('programme_mentor_invited', "{$programme->organisation->name} invites you to mentor in a programme", [
            "{$programme->organisation->name} invites you to be a mentor in its programme \"{$programme->title}\". Accept or decline the invitation in your Mentor workspace.",
        ], self::MENTOR_PATH));
    }

    public function offered(Member $member): void
    {
        $programme = $member->programme;
        $member->offeredMentor?->notify($this->mail('programme_participant_offered', "{$programme->organisation->name} asks you to mentor a programme participant", [
            "{$programme->organisation->name} asks you to mentor {$member->mentee?->full_name} in the programme \"{$programme->title}\". Accept or decline within ".Member::OFFER_DAYS.' days.',
        ], self::MENTOR_PATH));
    }

    public function matched(Member $member, User $mentor): void
    {
        $programme = $member->programme;
        $member->mentee?->notify($this->mail('programme_matched', "You have a mentor in {$programme->title}", [
            "{$mentor->full_name} is your mentor in the programme \"{$programme->title}\". Your mentorship has started; you will find it in YTP.",
        ]));
    }

    /** Coordinators: a participant waits for a (new) mentor. */
    public function waitingAgain(Member $member, string $why): void
    {
        $programme = $member->programme;
        if ($programme === null) {
            return;
        }
        Notification::send($this->organisations->coordinators($programme->organisation_id), new OpportunityNotice('programme_participant_waiting', 'employer',
            'A programme participant is waiting for a mentor', ["{$member->mentee?->full_name} in \"{$programme->title}\" is waiting for a mentor: {$why} Offer them to one of the programme's mentors."],
            "/app/employer/organisations/{$programme->organisation_id}/mentorship"));
    }

    public function removed(Member $member): void
    {
        $programme = $member->programme;
        $member->mentee?->notify($this->mail('programme_removed', "You are no longer in {$programme->title}", [
            "{$programme->organisation->name} has removed you from the programme \"{$programme->title}\".",
            "Their reason: {$member->removal_reason}",
        ]));
    }

    public function mentorLeft(User $mentee, Programme $programme): void
    {
        $mentee->notify($this->mail('programme_mentor_left', "Your mentor has left {$programme->title}", [
            "Your mentor is no longer part of the programme \"{$programme->title}\", so your mentorship in it has ended. The programme will find you a new mentor; your earlier mentorship stays in your records.",
        ]));
    }

    /** P8: 14 days before the end date, to both people in each open programme mentorship. */
    public function endingSoon(Programme $programme): void
    {
        $date = $programme->ends_on->format('j F Y');
        foreach (Mentorship::with(['mentor', 'mentee'])->where('programme_id', $programme->id)->whereIn('status', Mentorship::OPEN)->get() as $mentorship) {
            $mentorship->mentee?->notify($this->mail('programme_ending', "{$programme->title} ends on {$date}", [
                "The programme \"{$programme->title}\" ends on {$date}, and your mentorship in it ends with it. You can download your end-of-mentorship summary afterwards, and ask your mentor directly if you want to carry on.",
            ]));
            $mentorship->mentor?->notify($this->mail('programme_ending', "{$programme->title} ends on {$date}", [
                "The programme \"{$programme->title}\" ends on {$date}, and your mentorship with {$mentorship->mentee?->full_name} in it ends with it.",
            ], self::MENTOR_PATH));
        }
    }

    /** P8: after completion, both people in each mentorship that completed with the programme. */
    public function afterCompletion(Programme $programme): void
    {
        foreach (Mentorship::with(['mentor', 'mentee'])->where('programme_id', $programme->id)->where('end_reason', 'programme_completed')
            ->where('ended_at', '>=', now()->subHour())->get() as $mentorship) {
            $line = "The programme \"{$programme->title}\" has completed, and your mentorship in it is complete. Your end-of-mentorship summary is in YTP.";
            $mentorship->mentee?->notify($this->mail('programme_completed', "{$programme->title} has completed", [$line]));
            $mentorship->mentor?->notify($this->mail('programme_completed', "{$programme->title} has completed", [$line], self::MENTOR_PATH));
        }
    }

    /** @param list<string> $lines */
    private function mail(string $kind, string $subject, array $lines, string $path = self::MENTEE_PATH): OpportunityNotice
    {
        return new OpportunityNotice($kind, 'mentorship', $subject, $lines, $path, channels: ['mail']);
    }
}
