<?php

namespace App\Modules\Mentorship\Services;

use App\Models\User;
use App\Modules\Mentorship\Models\Mentorship;
use App\Modules\Mentorship\Models\MentorshipRequest;
use App\Modules\Mentorship\Notifications\MentorshipNotice;
use App\Modules\Opportunities\Notifications\OpportunityNotice;
use Illuminate\Support\Facades\Notification;

/**
 * Mentorship request and mentorship notices (M7.4 §4.4, D-156). Since M7.8a (D-189) mentors and mentees get
 * each notice in their mentorship notification list, and by email unless they turned off its group.
 * Coordinators get the Employer workspace list too, as in M7.3. Blocks never send anything (K5).
 * Emails name only what the recipient may already see; an organisation request does not name the
 * offered mentor to the mentee until they accept.
 */
class MentorshipNotices
{
    private const MENTEE_PATH = '/app/mentorship';

    private const MENTOR_PATH = '/app/mentor';

    public function __construct(private readonly OrganisationMentorship $organisations) {}

    public function requestSent(MentorshipRequest $request): void
    {
        $mentee = $request->mentee->full_name;
        if ($request->toOrganisation()) {
            $this->toCoordinators($request, 'mentorship_request_received', "{$mentee} asks your organisation for mentorship",
                "{$mentee} has asked {$request->organisation->name} for mentorship. Offer the request to one of your affiliated mentors, or decline it, within ".MentorshipRequest::WAIT_DAYS.' days.');

            return;
        }
        $request->mentor->notify($this->mail('mentorship_request_received', "{$mentee} asks you for mentorship", [
            "{$mentee} has sent you a mentorship request on YTP. Accept or decline it within ".MentorshipRequest::WAIT_DAYS.' days; after that it expires.',
        ], self::MENTOR_PATH));
    }

    public function offered(MentorshipRequest $request): void
    {
        $request->offeredMentor?->notify($this->mail('mentorship_request_offered', "{$request->organisation->name} asks you to mentor someone", [
            "{$request->organisation->name} has offered you a mentorship request from {$request->mentee->full_name}. Accept or decline it within ".MentorshipRequest::WAIT_DAYS.' days.',
        ], self::MENTOR_PATH));
    }

    public function offerReturned(MentorshipRequest $request, string $why): void
    {
        $this->toCoordinators($request, 'mentorship_offer_returned', 'A mentorship request is back with your organisation',
            "The request from {$request->mentee->full_name} is back with {$request->organisation->name}: {$why} You can offer it to another affiliated mentor or decline it.");
    }

    public function accepted(MentorshipRequest $request, Mentorship $mentorship): void
    {
        $mentor = $mentorship->mentor?->full_name ?? 'Your mentor';
        $via = $request->toOrganisation() ? " through {$request->organisation->name}" : '';
        $request->mentee->notify($this->mail('mentorship_request_accepted', 'Your mentorship request was accepted', [
            "{$mentor} has accepted your mentorship request{$via}. Your mentorship has started; you will find it in YTP.",
        ], self::MENTEE_PATH));
    }

    public function declined(MentorshipRequest $request): void
    {
        $who = $request->toOrganisation() ? $request->organisation->name : $request->mentor->full_name;
        $request->mentee->notify($this->mail('mentorship_request_declined', 'Your mentorship request was declined', array_values(array_filter([
            "{$who} has declined your mentorship request. You can ask another mentor or organisation.",
            $request->decline_message ? "Their message: {$request->decline_message}" : null,
        ])), self::MENTEE_PATH));
    }

    public function expired(MentorshipRequest $request): void
    {
        $who = $request->toOrganisation() ? $request->organisation?->name : $request->mentor?->full_name;
        $request->mentee?->notify($this->mail('mentorship_request_expired', 'Your mentorship request has expired', [
            'Your mentorship request'.($who ? " to {$who}" : '').' was not answered in time and has expired. You can ask another mentor or organisation.',
        ], self::MENTEE_PATH));
    }

    /** The other person, when a mentorship ends. $line explains it without naming a block or a role removal. */
    public function ended(User $recipient, string $line, bool $recipientIsMentor): void
    {
        $recipient->notify($this->mail('mentorship_ended', 'A mentorship has ended', [$line], $recipientIsMentor ? self::MENTOR_PATH : self::MENTEE_PATH));
    }

    /** @param list<string> $lines */
    private function mail(string $kind, string $subject, array $lines, string $path): OpportunityNotice
    {
        return MentorshipNotice::make($kind, $subject, $lines, $path);
    }

    private function toCoordinators(MentorshipRequest $request, string $kind, string $subject, string $line): void
    {
        Notification::send($this->organisations->coordinators($request->organisation_id), new OpportunityNotice($kind, 'employer', $subject, [$line],
            "/app/employer/organisations/{$request->organisation_id}/mentorship"));
    }
}
