<?php

namespace App\Modules\Opportunities\Services;

use App\Models\User;
use App\Modules\Opportunities\Models\Application;
use App\Modules\Opportunities\Models\EmployerNoticePreference;
use App\Modules\Opportunities\Models\Interview;
use App\Modules\Opportunities\Models\OpportunityAppeal;
use App\Modules\Opportunities\Models\OpportunityModerationAction;
use App\Modules\Opportunities\Models\Organisation;
use App\Modules\Opportunities\Models\OrganisationMember;
use App\Modules\Opportunities\Models\Posting;
use App\Modules\Opportunities\Models\TalentInvitation;
use App\Modules\Opportunities\Notifications\OpportunityNotice;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Who is told what about jobs and internships (M3.8, M3_PLAN §M3.8, D-113). Every notice goes by
 * email and into the recipient's list for one workspace, after the change is committed.
 *  - young people: application sent, application status changed, invitation to apply;
 *  - an organisation's owners (and a posting's creator, if still a member): verification decision,
 *    new applications (straight away, M3.10, or a daily digest for those who choose it), posting closing soon or closed, moderation actions and review
 *    decisions, verification expiring soon.
 * Notices never name moderators or reviewers, and organisations are never told who reported them.
 */
class OpportunityNotifier
{
    /** Days before closing that the reminder is sent. */
    public const CLOSING_SOON_DAYS = 3;

    /** Days before expiry that the verification reminder is sent. */
    public const VERIFICATION_REMINDER_DAYS = 30;

    private const STATUS_TEXT = [
        Application::UNDER_REVIEW => 'is being reviewed',
        Application::SHORTLISTED => 'has been shortlisted',
        Application::SELECTED => 'has been selected',
        Application::UNSUCCESSFUL => 'was not successful this time',
    ];

    private const ACTION_TEXT = [
        'hide_posting' => 'YTP has hidden your posting "%s".',
        'remove_posting' => 'YTP has removed your posting "%s".',
        'restore_posting' => 'YTP has restored your posting "%s".',
        'suspend_organisation' => 'YTP has suspended %s.',
        'lift_suspension' => 'YTP has lifted the suspension of %s.',
    ];

    public function applicationReceived(Application $application): void
    {
        $application->loadMissing(['posting.organisation', 'applicant']);
        $posting = $application->posting;
        $this->send($application->applicant, new OpportunityNotice('application_received', 'talent',
            "Your application for {$posting->title} was sent",
            [
                "Your application for {$posting->title} at {$posting->organisation->name} was sent.",
                'You can follow its progress, or withdraw it, in Jobs & Internships, My applications.',
            ],
            "/app/talent/jobs/applications/{$application->id}"));
    }

    public function applicationStatusChanged(Application $application, string $to): void
    {
        if (! isset(self::STATUS_TEXT[$to])) {
            return;
        }
        $application->loadMissing(['posting.organisation', 'applicant']);
        $posting = $application->posting;
        $this->send($application->applicant, new OpportunityNotice('application_status_changed', 'talent',
            "Update on your application for {$posting->title}",
            ["Your application for {$posting->title} at {$posting->organisation->name} ".self::STATUS_TEXT[$to].'.'],
            "/app/talent/jobs/applications/{$application->id}"));
    }

    public function invitationSent(TalentInvitation $invitation): void
    {
        $invitation->loadMissing(['organisation', 'posting']);
        $user = User::find($invitation->user_id);
        $this->send($user, new OpportunityNotice('talent_invitation', 'talent',
            "{$invitation->organisation->name} invites you to apply",
            [
                "{$invitation->organisation->name} found your profile and invites you to apply for {$invitation->posting->title}.",
                'You decide whether to apply. Nothing more is shared with the organisation unless you do. You can decline or report the invitation in Jobs & Internships.',
            ],
            '/app/talent/jobs'));
    }

    public function verificationDecided(Organisation $organisation, string $decision, string $reason): void
    {
        [$subject, $text] = match ($decision) {
            Organisation::VERIFIED => ["{$organisation->name} is verified", "{$organisation->name} is now verified on YTP. You can publish opportunities."],
            Organisation::CHANGES_REQUESTED => ["Changes requested for {$organisation->name}", "YTP asks for changes before verifying {$organisation->name}."],
            default => ["{$organisation->name} was not verified", "YTP could not verify {$organisation->name}."],
        };
        // D-104 item 4: owners see the reason for changes or a rejection; an approval note stays internal.
        $lines = $decision === Organisation::VERIFIED ? [$text] : [$text, "Reason: {$reason}"];
        $this->toOwners($organisation, null, new OpportunityNotice('verification_decided', 'employer', $subject,
            $lines, "/app/employer/organisations/{$organisation->id}/verification"));
    }

    public function moderationAction(OpportunityModerationAction $action): void
    {
        $action->loadMissing('posting');
        $organisation = Organisation::find($action->organisation_id);
        if ($organisation === null) {
            return;
        }
        $text = sprintf(self::ACTION_TEXT[$action->action] ?? 'YTP took an action on %s.', $action->posting?->title ?? $organisation->name);
        $this->toOwners($organisation, null, new OpportunityNotice('moderation_action', 'employer', 'A YTP notice for '.$organisation->name,
            [$text, "Reason: {$action->reason}", 'See YTP notices to read it or ask for a review.'],
            "/app/employer/organisations/{$action->organisation_id}/notices"));
    }

    public function appealDecided(OpportunityAppeal $appeal): void
    {
        $organisation = Organisation::find($appeal->organisation_id);
        if ($organisation === null) {
            return;
        }
        $text = $appeal->status === 'overturned'
            ? 'YTP reviewed your request and reversed its action.'
            : 'YTP reviewed your request and kept its action.';
        $this->toOwners($organisation, null, new OpportunityNotice('appeal_decided', 'employer', 'Your review request was decided',
            [$text, "Reason: {$appeal->decision_reason}"], "/app/employer/organisations/{$organisation->id}/notices"));
    }

    /** M3.9.3: a proposed or new interview time, to the applicant (no place or link in the notice: see YTP). */
    public function interviewProposed(Application $application, Interview $interview, bool $rescheduled): void
    {
        $application->loadMissing(['posting.organisation', 'applicant']);
        $posting = $application->posting;
        $this->send($application->applicant, new OpportunityNotice('interview_proposed', 'talent',
            ($rescheduled ? 'New interview time' : 'Interview invitation')." for {$posting->title}",
            [
                "{$posting->organisation->name} ".($rescheduled ? 'proposes a new interview time' : 'invites you to an interview')." for {$posting->title}: ".self::when($interview).'.',
                'Open your application on YTP to see the details, then accept or ask for another time.',
            ],
            "/app/talent/jobs/applications/{$application->id}"));
    }

    /** M3.9.3: the applicant accepted or asked for another time, to the posting's organisation recipients. */
    public function interviewAnswered(Application $application, Interview $interview): void
    {
        $application->loadMissing('posting.organisation');
        $posting = $application->posting;
        $text = $interview->status === Interview::ACCEPTED
            ? 'An applicant accepted the interview on '.self::when($interview)." for {$posting->title}."
            : 'An applicant asked for another interview time for '.$posting->title.'. Open the application to read the message and propose a new time.';
        $this->toOwners($posting->organisation, $posting, new OpportunityNotice('interview_answered', 'employer',
            $interview->status === Interview::ACCEPTED ? "Interview accepted: {$posting->title}" : "Another interview time asked: {$posting->title}",
            [$text], "/app/employer/organisations/{$posting->organisation_id}/postings/{$posting->id}/applications/{$application->id}"));
    }

    /** M3.9.3: a cancelled interview, to the applicant (cancelled by the organisation) or to the organisation (withdrawn). */
    public function interviewCancelled(Application $application, Interview $interview, bool $toApplicant): void
    {
        $application->loadMissing(['posting.organisation', 'applicant']);
        $posting = $application->posting;
        if ($toApplicant) {
            $this->send($application->applicant, new OpportunityNotice('interview_cancelled', 'talent', "Interview cancelled: {$posting->title}",
                ["{$posting->organisation->name} cancelled the interview on ".self::when($interview)." for {$posting->title}.", "Reason: {$interview->cancel_reason}"],
                "/app/talent/jobs/applications/{$application->id}"));

            return;
        }
        $this->toOwners($posting->organisation, $posting, new OpportunityNotice('interview_cancelled', 'employer', "Interview cancelled: {$posting->title}",
            ['The interview on '.self::when($interview)." for {$posting->title} was cancelled because the applicant withdrew the application."],
            "/app/employer/organisations/{$posting->organisation_id}/postings/{$posting->id}/applications"));
    }

    private static function when(Interview $interview): string
    {
        return $interview->starts_at->copy()->setTimezone('Africa/Lusaka')->format('l j F Y \a\t H:i').' (Lusaka time)';
    }

    public function postingClosed(Posting $posting): void
    {
        $posting->loadMissing('organisation');
        $this->toOwners($posting->organisation, $posting, new OpportunityNotice('posting_closed', 'employer', "{$posting->title} has closed",
            ["{$posting->title} reached its closing date and no longer accepts applications.", 'You can keep reviewing the applications you received.'],
            "/app/employer/organisations/{$posting->organisation_id}/postings/{$posting->id}"));
    }

    /**
     * The daily round (scheduled): new applications in the last 24 hours (one digest per posting),
     * postings closing within three days, and verifications expiring within 30 days. Reminders carry
     * a key, so each is sent once even if the round runs again.
     *
     * @return array{digests: int, closing: int, expiring: int}
     */
    public function dailyRound(): array
    {
        $counts = ['digests' => 0, 'closing' => 0, 'expiring' => 0];
        $today = now('Africa/Lusaka')->toDateString();

        $fresh = Application::where('submitted_at', '>', now()->subDay())->whereNull('anonymised_at')
            ->select('posting_id', DB::raw('count(*) as n'))->groupBy('posting_id')->pluck('n', 'posting_id');
        foreach (Posting::with('organisation')->whereIn('id', $fresh->keys())->get() as $posting) {
            $n = (int) $fresh[$posting->id];
            $notice = new OpportunityNotice('new_applications', 'employer',
                "{$n} new ".($n === 1 ? 'application' : 'applications')." for {$posting->title}",
                ["{$posting->title} received {$n} new ".($n === 1 ? 'application' : 'applications').' in the last 24 hours.'],
                "/app/employer/organisations/{$posting->organisation_id}/postings/{$posting->id}/applications",
                "digest:{$posting->id}:{$today}");
            // M3.10.1 (D-134 T1): only people who chose one summary a day; the others were told at once.
            foreach ($this->organisationRecipients($posting->organisation, $posting) as $user) {
                if (EmployerNoticePreference::modeFor($user->id, $posting->organisation_id) === EmployerNoticePreference::DAILY) {
                    $counts['digests'] += $this->send($user, $notice);
                }
            }
        }

        foreach (Posting::with('organisation')->where('status', Posting::PUBLISHED)->where('moderation_status', Posting::VISIBLE)
            ->whereBetween('closes_at', [now(), now()->addDays(self::CLOSING_SOON_DAYS)])->get() as $posting) {
            $counts['closing'] += $this->toOwners($posting->organisation, $posting, new OpportunityNotice('posting_closing_soon', 'employer',
                "{$posting->title} closes soon",
                ["{$posting->title} closes on {$posting->closes_at->timezone('Africa/Lusaka')->format('j F Y')}. After that it takes no new applications."],
                "/app/employer/organisations/{$posting->organisation_id}/postings/{$posting->id}",
                "closing:{$posting->id}:{$posting->closes_at->toDateString()}"));
        }

        foreach (Organisation::where('verification_status', Organisation::VERIFIED)
            ->whereBetween('verification_expires_at', [now(), now()->addDays(self::VERIFICATION_REMINDER_DAYS)])->get() as $organisation) {
            $counts['expiring'] += $this->toOwners($organisation, null, new OpportunityNotice('verification_expiring', 'employer',
                "{$organisation->name}'s verification expires soon",
                ["The verification of {$organisation->name} expires on {$organisation->verification_expires_at->timezone('Africa/Lusaka')->format('j F Y')}. After that you cannot publish until it is renewed.",
                    'Submit up-to-date evidence in Verification to renew it.'],
                "/app/employer/organisations/{$organisation->id}/verification",
                "expiring:{$organisation->id}:{$organisation->verification_expires_at->toDateString()}"));
        }

        return $counts;
    }

    /** The organisation's owners, and the posting's creator if still a member. @return Collection<int, User> */
    public function organisationRecipients(Organisation $organisation, ?Posting $posting): Collection
    {
        $ids = OrganisationMember::where('organisation_id', $organisation->id)
            ->where(fn ($q) => $q->where('role', 'owner')->when($posting?->created_by, fn ($w, $creator) => $w->orWhere('user_id', $creator)))
            ->pluck('user_id');

        return User::whereIn('id', $ids)->where('status', 'active')->get();
    }

    /** @return int the number of people notified */
    private function toOwners(Organisation $organisation, ?Posting $posting, OpportunityNotice $notice): int
    {
        $sent = 0;
        foreach ($this->organisationRecipients($organisation, $posting) as $user) {
            $sent += $this->send($user, $notice);
        }

        return $sent;
    }

    /** @return int 1 when sent, 0 when skipped (no account, inactive, or a reminder already sent) */
    private function send(?User $user, OpportunityNotice $notice): int
    {
        if ($user === null || $user->status !== 'active') {
            return 0;
        }
        if ($notice->key !== null && $user->notifications()->where('data->key', $notice->key)->exists()) {
            return 0;
        }
        Notification::send($user, $notice);

        return 1;
    }
}
