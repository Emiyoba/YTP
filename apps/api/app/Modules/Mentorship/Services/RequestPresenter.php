<?php

namespace App\Modules\Mentorship\Services;

use App\Models\User;
use App\Modules\Cvs\Services\CvSnapshotBuilder;
use App\Modules\Mentorship\Models\Mentorship;
use App\Modules\Mentorship\Models\MentorshipActionItem;
use App\Modules\Mentorship\Models\MentorshipMilestone;
use App\Modules\Mentorship\Models\MentorshipProfileView;
use App\Modules\Mentorship\Models\MentorshipRequest as Req;
use App\Modules\Mentorship\Models\MentorshipSession;
use App\Modules\Mentorship\Models\MentorTopic;
use App\Modules\Opportunities\Services\Applications;
use App\Modules\Talent\Models\TalentProfile;

/**
 * What each side sees of a request and a mentorship (M7.4 §4.3, §4.4, D-156).
 *  - The mentee never sees who an organisation offered their request to until it is accepted, and never
 *    learns that a block or a removed role ended something (shown as "Cancelled" or "Ended").
 *  - A shared talent profile (K4) is the same filtered view employers get (D-077, through the shared
 *    section filter), without email, town or province (online-only mentorship, P6); each opening is
 *    recorded and listed for the mentee.
 */
class RequestPresenter
{
    public function __construct(private readonly CvSnapshotBuilder $sections, private readonly Messages $messages) {}

    /** A waiting request whose wait is over shows as expired, or (an organisation's lapsed offer) as waiting. */
    public static function shownStatus(Req $request): string
    {
        if (in_array($request->status, Req::WAITING, true) && ! $request->expires_at->isFuture()) {
            return $request->status === Req::OFFERED && $request->finalDeadline()->isFuture() ? Req::PENDING : Req::EXPIRED;
        }

        return $request->status;
    }

    /** @return array<string, mixed> */
    private function common(Req $request): array
    {
        return [
            'id' => $request->id,
            'status' => self::shownStatus($request),
            'objectives' => $request->objectives,
            'message' => $request->message,
            'background' => $request->background,
            'frequency' => $request->frequency,
            'duration_months' => $request->duration_months,
            'share_talent_profile' => $request->share_talent_profile,
            'topics' => $request->topics->map(fn (MentorTopic $t) => $t->name)->values(),
            'sent_at' => $request->created_at->toIso8601ZuluString(),
            'expires_at' => $request->expires_at->toIso8601ZuluString(),
            'responded_at' => $request->responded_at?->toIso8601ZuluString(),
        ];
    }

    /** @return array<string, mixed> */
    public function forMentee(Req $request): array
    {
        $status = self::shownStatus($request);

        return $this->common($request) + [
            'to' => $request->toOrganisation()
                ? ['kind' => 'organisation', 'name' => $request->organisation?->name]
                : ['kind' => 'mentor', 'name' => $request->mentor?->full_name ?? 'Deleted account'],
            // "With the organisation" or "A mentor is considering it"; never the mentor's name before acceptance.
            'stage' => $request->toOrganisation() && in_array($status, Req::WAITING, true) ? $status : null,
            'decline_message' => $request->decline_message,
        ];
    }

    /** @return array<string, mixed> */
    public function forMentor(User $mentor, Req $request): array
    {
        return $this->common($request) + [
            'mentee' => $request->mentee?->full_name,
            'organisation' => $request->organisation?->name,
            'offered' => $request->offered_mentor_id === $mentor->id && $request->mentor_id === null,
            'can_answer' => $request->isWaiting() && (($request->status === Req::PENDING && $request->mentor_id === $mentor->id)
                || ($request->status === Req::OFFERED && $request->offered_mentor_id === $mentor->id)),
        ];
    }

    /** @return array<string, mixed> */
    public function forOrganisation(Req $request): array
    {
        $status = self::shownStatus($request);

        return $this->common($request) + [
            'mentee' => $request->mentee?->full_name,
            'offered_to' => $request->offeredMentor?->full_name,
            'decline_message' => $request->decline_message,
            'can_offer' => $status === Req::PENDING && $request->isWaiting(),
        ];
    }

    /**
     * The mentee's talent profile, if they chose to share it, and the opening recorded (K4).
     *
     * @return array<string, mixed>|null
     */
    public function sharedProfile(Req $request, User $viewer, ?string $organisationId): ?array
    {
        if (! $request->share_talent_profile) {
            return null;
        }
        $shown = $this->talentProfile($request->mentee_id);
        if ($shown === null) {
            return null;
        }
        MentorshipProfileView::create(['mentorship_request_id' => $request->id, 'viewer_id' => $viewer->id, 'organisation_id' => $organisationId, 'viewed_at' => now()]);

        return $shown;
    }

    /**
     * The D-077 filtered view of a person's talent profile, as employers see it (no email, town or province).
     * The caller records the opening. Also used for programme applications (M7.7a).
     *
     * @return array<string, mixed>|null
     */
    public function talentProfile(?string $userId): ?array
    {
        $profile = $userId === null ? null : TalentProfile::with(['user', 'careerInterests', 'industries'])->where('user_id', $userId)->first();
        if ($profile === null) {
            return null;
        }

        return [
            'name' => $profile->user->full_name,
            'self_declared' => true,
            'category' => $profile->category,
            'headline' => $profile->headline,
            'bio' => $profile->bio,
            'career_interests' => $profile->careerInterests->pluck('title')->values()->all(),
            'industries' => $profile->industries->pluck('name')->values()->all(),
            'sections' => collect(Applications::SECTIONS)->mapWithKeys(fn (string $key) => [$key => $this->sections->sectionItems($profile->user, $key)->all()])->all(),
        ];
    }

    /** @return array<string, mixed> */
    public function mentorship(User $viewer, Mentorship $mentorship): array
    {
        $asMentor = $mentorship->mentor_id === $viewer->id;
        $other = $asMentor ? $mentorship->mentee : $mentorship->mentor;
        $endedByViewer = $mentorship->ended_by === $viewer->id;

        return [
            'id' => $mentorship->id,
            'role' => $asMentor ? 'mentor' : 'mentee',
            'other' => $other?->full_name ?? 'Deleted account',
            'organisation' => $mentorship->organisation?->name,
            'programme' => $mentorship->programme_id === null ? null : ['id' => $mentorship->programme_id, 'title' => $mentorship->programme?->title,
                'ends_on' => $mentorship->programme?->ends_on->toDateString()],
            'status' => $mentorship->status,
            'topics' => $mentorship->request?->topics->map(fn (MentorTopic $t) => $t->name)->values() ?? [],
            'started_at' => $mentorship->started_at->toIso8601ZuluString(),
            'ended_at' => $mentorship->ended_at?->toIso8601ZuluString(),
            // The person who blocked sees why; the other never learns of a block or a removed role.
            'ended_by_you' => $mentorship->ended_at !== null ? $endedByViewer : null,
            'end_note' => $mentorship->status === Mentorship::COMPLETED ? $mentorship->end_note : null,
            'request_id' => $mentorship->request_id,
            // M7.5a (D-161): what the lists show of the work together.
            'next_session_at' => $mentorship->isOpen()
                ? MentorshipSession::where('mentorship_id', $mentorship->id)->whereIn('status', MentorshipSession::FIXED)->where('starts_at', '>', now())
                    ->orderBy('starts_at')->first(['starts_at'])?->starts_at->toIso8601ZuluString() : null,
            'milestones_waiting' => $mentorship->isOpen()
                ? MentorshipMilestone::where('mentorship_id', $mentorship->id)->where('status', MentorshipMilestone::MARKED_DONE)->count() : 0,
            // M7.5b: open action items.
            'open_actions' => $mentorship->isOpen()
                ? MentorshipActionItem::where('mentorship_id', $mentorship->id)->whereNull('done_at')->count() : 0,
            // M7.8b (Q11): messages from the other person the viewer has not read, also after the end.
            'unread_messages' => in_array($viewer->id, [$mentorship->mentor_id, $mentorship->mentee_id], true) ? $this->messages->unread($viewer, $mentorship) : 0,
        ];
    }

    /** @return array<string, mixed> */
    public function view(MentorshipProfileView $view): array
    {
        return [
            'viewed_at' => $view->viewed_at->toIso8601ZuluString(),
            'by' => $view->organisation_id !== null
                ? ($view->organisation?->name ?? 'An organisation')
                : ($view->viewer?->full_name ?? 'Deleted account'),
            'request_id' => $view->mentorship_request_id,
            'programme_application_id' => $view->programme_application_id,
        ];
    }
}
