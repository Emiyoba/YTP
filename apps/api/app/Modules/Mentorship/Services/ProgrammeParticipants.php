<?php

namespace App\Modules\Mentorship\Services;

use App\Models\User;
use App\Modules\Mentorship\Models\MentorAffiliation;
use App\Modules\Mentorship\Models\MentorProfile;
use App\Modules\Mentorship\Models\Mentorship;
use App\Modules\Mentorship\Models\MentorshipBlock;
use App\Modules\Mentorship\Models\MentorshipProgramme as Programme;
use App\Modules\Mentorship\Models\MentorshipProgrammeApplication as Application;
use App\Modules\Mentorship\Models\MentorshipProgrammeMember as Member;
use App\Modules\Mentorship\Models\MentorshipProgrammeMentor as ProgrammeMentor;
use App\Modules\Mentorship\Models\OrganisationMemberPermission as Key;
use App\Modules\Opportunities\Models\OrganisationMember;
use App\Modules\Talent\Models\TalentProfile;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Applying to and taking part in programmes (M7.7a, M7_7_PLAN §4.2, D-179).
 *  - P3, P4: applications only; the applicant confirms the eligibility points; "first come" accepts at once
 *    while places remain, "reviewed" waits for a manager. At most 3 waiting applications a person (P7).
 *  - P5: an accepted applicant confirms within 7 days (or the place lapses) and waits for a mentor; a
 *    coordinator offers them to one programme mentor, who accepts (a programme mentorship starts) or
 *    declines; an offer lapses after 7 days. Capacity and the programme's per-mentor limit are checked under
 *    the lock on the mentor profile, as for requests.
 *  - P9: when a programme mentorship ends for any reason except the participant leaving or the programme
 *    ending, the participant waits for a new mentor. Nothing private moves to the next mentor.
 */
class ProgrammeParticipants
{
    public function __construct(
        private readonly Programmes $programmes,
        private readonly OrganisationMentorship $organisations,
        private readonly Mentorships $mentorships,
        private readonly ProgrammeNotices $notices,
    ) {}

    /* The applicant ---------------------------------------------------------------------------- */

    /** @param array{statement: string, eligibility_confirmed: bool, share_talent_profile?: bool} $data */
    public function apply(User $applicant, string $programmeId, array $data): Application
    {
        if ($applicant->mentorship_adult_declared_at === null) {
            throw ValidationException::withMessages(['application' => 'Confirm that you are 18 or over before applying.']);
        }
        $share = (bool) ($data['share_talent_profile'] ?? false);
        if ($share && ! TalentProfile::where('user_id', $applicant->id)->exists()) {
            throw ValidationException::withMessages(['share_talent_profile' => 'You have no YTP profile to share. Leave this box unticked.']);
        }
        try {
            $application = DB::transaction(function () use ($applicant, $programmeId, $data, $share) {
                User::whereKey($applicant->id)->lockForUpdate()->firstOrFail();
                $programme = Programme::with('organisation')->whereKey($programmeId)->lockForUpdate()->first();
                abort_if($programme === null || ! $this->programmes->listedToMentees($programme), 404);
                if ($programme->status !== Programme::OPEN) {
                    throw ValidationException::withMessages(['application' => 'This programme is not taking applications now.']);
                }
                if (ProgrammeMentor::where('programme_id', $programme->id)->where('user_id', $applicant->id)->whereIn('status', [ProgrammeMentor::INVITED, ProgrammeMentor::ACTIVE])->exists()) {
                    throw ValidationException::withMessages(['application' => 'You are a mentor in this programme.']);
                }
                if (Application::where('programme_id', $programme->id)->where('applicant_id', $applicant->id)->whereIn('status', [...Application::WAITING, Application::CONFIRMED])->exists()) {
                    throw ValidationException::withMessages(['application' => 'You have already applied to this programme.']);
                }
                if (Application::where('applicant_id', $applicant->id)->whereIn('status', Application::WAITING)->count() >= Application::MAX_WAITING_PER_PERSON) {
                    throw ValidationException::withMessages(['application' => 'You already have '.Application::MAX_WAITING_PER_PERSON.' programme applications waiting. Wait for an answer, or withdraw one, first.']);
                }
                $firstCome = $programme->admission === 'first_come';
                if ($firstCome && $this->programmes->placesTaken($programme) >= $programme->places) {
                    throw ValidationException::withMessages(['application' => 'All places in this programme are taken.']);
                }
                $application = Application::create([
                    'programme_id' => $programme->id, 'applicant_id' => $applicant->id, 'statement' => $data['statement'],
                    'eligibility_confirmed' => true, 'share_talent_profile' => $share, 'status' => Application::SUBMITTED,
                ]);
                $this->programmes->event($programme, 'application', $application->id, null, Application::SUBMITTED, 'applied', $applicant);
                if ($firstCome) {
                    $this->accept($programme, $application, null, null);
                }

                return $application;
            });
        } catch (QueryException $e) {
            if (str_contains($e->getMessage(), 'mentorship_programme_applications_one_open')) {
                throw ValidationException::withMessages(['application' => 'You have already applied to this programme.']);
            }
            throw $e;
        }
        $application->load(['applicant', 'programme.organisation']);
        $this->notices->applicationReceived($application);
        if ($application->status === Application::ACCEPTED) {
            $this->notices->applicationAccepted($application);
        }

        return $application;
    }

    /** @return Collection<int, Application> */
    public function applicationsOf(User $applicant): Collection
    {
        return Application::with(['programme.organisation:id,name'])->where('applicant_id', $applicant->id)
            ->orderByRaw("CASE WHEN status IN ('submitted', 'accepted', 'confirmed') THEN 0 ELSE 1 END")->orderByDesc('created_at')->orderByDesc('id')->limit(100)->get();
    }

    public function withdraw(User $applicant, string $applicationId): Application
    {
        return DB::transaction(function () use ($applicant, $applicationId) {
            $application = $this->own($applicant, $applicationId);
            if (! in_array($application->status, Application::WAITING, true)) {
                throw ValidationException::withMessages(['application' => $application->status === Application::CONFIRMED
                    ? 'You have confirmed your place. Leave the programme instead.' : 'This application is no longer waiting.']);
            }
            $this->moveApplication($application, Application::WITHDRAWN, 'withdrawn', $applicant, ['closed_at' => now()]);

            return $application;
        });
    }

    /** P5: the applicant confirms an accepted place within 7 days and starts waiting for a mentor. */
    public function confirm(User $applicant, string $applicationId): Member
    {
        return DB::transaction(function () use ($applicant, $applicationId) {
            $application = $this->own($applicant, $applicationId);
            $programme = Programme::whereKey($application->programme_id)->lockForUpdate()->firstOrFail();
            if ($application->status !== Application::ACCEPTED || ! $application->confirm_by?->isFuture()) {
                throw ValidationException::withMessages(['application' => 'There is no place waiting for you to confirm.']);
            }
            if (! in_array($programme->status, [Programme::PUBLISHED, Programme::OPEN, Programme::CLOSED, Programme::ACTIVE], true)) {
                throw ValidationException::withMessages(['application' => 'This programme cannot take participants at the moment.']);
            }
            $this->moveApplication($application, Application::CONFIRMED, 'confirmed', $applicant, ['confirmed_at' => now()]);
            $member = Member::create(['programme_id' => $programme->id, 'application_id' => $application->id, 'mentee_id' => $applicant->id,
                'status' => Member::WAITING, 'joined_at' => now()]);
            $this->programmes->event($programme, 'member', $member->id, null, Member::WAITING, 'joined', $applicant);

            return $member;
        });
    }

    /** The participant leaves (their programme mentorship ends, `left_programme`). */
    public function leave(User $applicant, string $applicationId): Member
    {
        $member = DB::transaction(function () use ($applicant, $applicationId) {
            $application = $this->own($applicant, $applicationId);
            $member = Member::where('application_id', $application->id)->whereIn('status', Member::OPEN)->lockForUpdate()->first();
            abort_if($member === null, 404);
            $this->endMember($member, Member::LEFT, 'left', $applicant, 'left_programme', null);
            $this->notices->participantLeft($member->load(['mentee', 'programme']));

            return $member;
        });

        return $member;
    }

    /* The organisation: deciding --------------------------------------------------------------- */

    public function decide(OrganisationMember $actor, string $programmeId, string $applicationId, bool $accept, ?string $message): Application
    {
        $application = DB::transaction(function () use ($actor, $programmeId, $applicationId, $accept, $message) {
            $programme = $this->programmes->managed($actor, $programmeId);
            $application = Application::whereKey($applicationId)->where('programme_id', $programme->id)->lockForUpdate()->first();
            abort_if($application === null, 404);
            if ($application->status !== Application::SUBMITTED) {
                throw ValidationException::withMessages(['application' => 'This application has already been answered.']);
            }
            if ($accept) {
                if (! in_array($programme->status, [Programme::OPEN, Programme::CLOSED, Programme::ACTIVE], true)) {
                    throw ValidationException::withMessages(['application' => 'Applications can be accepted only while the programme is open, closed for applications or active.']);
                }
                if ($this->programmes->placesTaken($programme) >= $programme->places) {
                    throw ValidationException::withMessages(['application' => 'All '.$programme->places.' places are taken. Add places, or wait for one to free up.']);
                }
                $this->accept($programme, $application, $actor->user, $message);
            } else {
                $this->moveApplication($application, Application::DECLINED, 'declined', $actor->user, [
                    'decided_by' => $actor->user_id, 'decided_at' => now(), 'decision_message' => $message ?: null, 'closed_at' => now(),
                ]);
            }

            return $application;
        });
        $application->load(['applicant', 'programme.organisation']);
        $accept ? $this->notices->applicationAccepted($application) : $this->notices->applicationDeclined($application);

        return $application;
    }

    /** Managers and coordinators may open the shared profile while the application or participation is open. */
    public function application(OrganisationMember $actor, string $programmeId, string $applicationId): Application
    {
        $programme = $this->programmes->find($actor, $programmeId);
        abort_unless($this->programmes->manages($actor, $programme) || $this->organisations->has($actor, Key::ADMIN) || $this->organisations->has($actor, Key::COORDINATOR), 403);
        $application = Application::with(['applicant', 'programme'])->whereKey($applicationId)->where('programme_id', $programme->id)->first();
        abort_if($application === null, 404);

        return $application;
    }

    public function profileOpen(Application $application): bool
    {
        return $application->share_talent_profile && (in_array($application->status, Application::WAITING, true)
            || ($application->status === Application::CONFIRMED && Member::where('application_id', $application->id)->whereIn('status', Member::OPEN)->exists()));
    }

    /* The organisation: matching --------------------------------------------------------------- */

    /**
     * Programme mentors a coordinator may offer this participant to (P5, P6): an active place, an active
     * affiliation, the Mentor role, a published or paused profile, a free place overall and under the
     * programme's per-mentor limit, no block either way and no open mentorship between them.
     *
     * @return Collection<int, User>
     */
    public function offerableMentors(Programme $programme, Member $member): Collection
    {
        $ids = ProgrammeMentor::where('programme_id', $programme->id)->where('status', ProgrammeMentor::ACTIVE)->where('user_id', '<>', $member->mentee_id)
            ->whereIn('user_id', MentorAffiliation::where('organisation_id', $programme->organisation_id)->where('status', MentorAffiliation::ACTIVE)->select('user_id'))
            ->whereNotIn('user_id', MentorshipBlock::hiddenFrom($member->mentee_id))->pluck('user_id');

        return User::whereKey($ids)->where('status', User::STATUS_ACTIVE)->get()
            ->filter(fn (User $u) => $this->mayMentor($programme, $u, $member, null))
            ->sortBy(fn (User $u) => $u->full_name)->values();
    }

    public function member(OrganisationMember $actor, string $programmeId, string $memberId): Member
    {
        $programme = $this->programmes->find($actor, $programmeId);
        $member = Member::with(['mentee', 'application', 'offeredMentor', 'mentorship.mentor'])->whereKey($memberId)->where('programme_id', $programme->id)->first();
        abort_if($member === null, 404);

        return $member;
    }

    public function offer(OrganisationMember $actor, string $programmeId, string $memberId, string $mentorId): Member
    {
        $this->organisations->require($actor, Key::COORDINATOR);
        $member = DB::transaction(function () use ($actor, $programmeId, $memberId, $mentorId) {
            MentorProfile::where('user_id', $mentorId)->lockForUpdate()->first();
            $programme = $this->programmes->find($actor, $programmeId, true);
            $member = Member::whereKey($memberId)->where('programme_id', $programme->id)->lockForUpdate()->first();
            abort_if($member === null, 404);
            if ($programme->status !== Programme::ACTIVE) {
                throw ValidationException::withMessages(['programme' => $programme->status === Programme::SUSPENDED
                    ? 'This programme is suspended. Resume it before matching participants.' : 'Participants are matched with mentors once the programme has started.']);
            }
            if ($member->status !== Member::WAITING) {
                throw ValidationException::withMessages(['member' => 'Only a participant waiting for a mentor can be offered to one.']);
            }
            if (! $this->offerableMentors($programme, $member)->contains('id', $mentorId)) {
                throw ValidationException::withMessages(['mentor_id' => 'Choose one of the programme\'s mentors who has a free place.']);
            }
            $member->forceFill(['status' => Member::OFFERED, 'offered_mentor_id' => $mentorId, 'offered_at' => now(),
                'offer_expires_at' => now()->addDays(Member::OFFER_DAYS)])->save();
            $this->programmes->event($programme, 'member', $member->id, Member::WAITING, Member::OFFERED, 'offered', $actor->user);

            return $member;
        });
        $this->notices->offered($member->load(['mentee', 'offeredMentor', 'programme.organisation', 'application']));

        return $member;
    }

    /** @return Collection<int, Member> offers waiting for this mentor */
    public function offersFor(User $mentor): Collection
    {
        return Member::with(['mentee:id,first_name,last_name', 'programme.organisation:id,name', 'application'])
            ->where('offered_mentor_id', $mentor->id)->where('status', Member::OFFERED)->where('offer_expires_at', '>', now())
            ->orderBy('offer_expires_at')->limit(50)->get();
    }

    public function acceptOffer(User $mentor, string $memberId): Mentorship
    {
        [$member, $mentorship] = DB::transaction(function () use ($mentor, $memberId) {
            // The mentor profile row serialises acceptances for the capacity check, as for requests (M7.4).
            $profile = MentorProfile::where('user_id', $mentor->id)->lockForUpdate()->first();
            $member = Member::whereKey($memberId)->where('offered_mentor_id', $mentor->id)->where('status', Member::OFFERED)->lockForUpdate()->first();
            abort_if($member === null || ! $member->offer_expires_at?->isFuture(), 404);
            $programme = Programme::whereKey($member->programme_id)->lockForUpdate()->firstOrFail();
            if ($programme->status !== Programme::ACTIVE) {
                throw ValidationException::withMessages(['offer' => 'This programme is not running at the moment.']);
            }
            if ($profile === null || ! in_array($profile->status, [MentorProfile::PUBLISHED, MentorProfile::PAUSED], true)) {
                throw ValidationException::withMessages(['offer' => 'Your mentor profile must be published (or paused) to accept.']);
            }
            if (! $this->mayMentor($programme, $mentor, $member, $member->id)) {
                throw ValidationException::withMessages(['offer' => 'You cannot take this participant now: your places may be full, or you are no longer in the programme.']);
            }
            $mentorship = $this->mentorships->startFromProgramme($programme, $member->mentee_id, $mentor);
            // M7.7b (P10): the programme's resources arrive with the match, in this transaction.
            app(ProgrammeDelivery::class)->applyTo($mentorship, $mentor);
            $member->forceFill(['status' => Member::MATCHED, 'offered_mentor_id' => null, 'offered_at' => null, 'offer_expires_at' => null, 'mentorship_id' => $mentorship->id])->save();
            $this->programmes->event($programme, 'member', $member->id, Member::OFFERED, Member::MATCHED, 'matched', $mentor);

            return [$member, $mentorship];
        });
        $this->notices->matched($member->load(['mentee', 'programme.organisation']), $mentor);

        return $mentorship;
    }

    public function declineOffer(User $mentor, string $memberId): void
    {
        $member = DB::transaction(function () use ($mentor, $memberId) {
            $member = Member::whereKey($memberId)->where('offered_mentor_id', $mentor->id)->where('status', Member::OFFERED)->lockForUpdate()->first();
            abort_if($member === null, 404);
            $this->backToWaiting($member, 'offer_declined', $mentor);

            return $member;
        });
        $this->notices->waitingAgain($member->load(['mentee', 'programme']), 'the mentor it was offered to declined.');
    }

    /** A manager removes a participant, with a reason the participant sees. */
    public function remove(OrganisationMember $actor, string $programmeId, string $memberId, string $reason): Member
    {
        $member = DB::transaction(function () use ($actor, $programmeId, $memberId, $reason) {
            $programme = $this->programmes->managed($actor, $programmeId);
            $member = Member::whereKey($memberId)->where('programme_id', $programme->id)->whereIn('status', Member::OPEN)->lockForUpdate()->first();
            abort_if($member === null, 404);
            $this->endMember($member, Member::REMOVED, 'removed', $actor->user, 'removed_from_programme', $reason);

            return $member;
        });
        $this->notices->removed($member->load(['mentee', 'programme.organisation']));

        return $member;
    }

    /* Endings and hand-over -------------------------------------------------------------------- */

    /**
     * Called by Mentorships when any mentorship closes. A programme mentorship ended in the ordinary way (by
     * either person, a block, the mentor's role or account going, or the mentor leaving the programme) sends
     * the participant back to wait for a new mentor (P9).
     */
    public function mentorshipEnded(Mentorship $mentorship, string $reason, ?User $actor): void
    {
        if ($mentorship->programme_id === null || in_array($reason, ['left_programme', 'removed_from_programme', 'programme_completed', 'programme_closed'], true)) {
            return;
        }
        $member = Member::where('mentorship_id', $mentorship->id)->where('status', Member::MATCHED)->lockForUpdate()->first();
        if ($member === null) {
            return;
        }
        $member->forceFill(['status' => Member::WAITING, 'mentorship_id' => null])->save();
        $programme = Programme::findOrFail($member->programme_id);
        $this->programmes->event($programme, 'member', $member->id, Member::MATCHED, Member::WAITING, 'mentorship_ended', $actor);
        // After commit, and only if the participant is still there (a deleted mentee's rows go with the account).
        DB::afterCommit(function () use ($member) {
            $fresh = Member::with(['mentee', 'programme'])->whereKey($member->id)->where('status', Member::WAITING)->first();
            if ($fresh !== null) {
                $this->notices->waitingAgain($fresh, 'their programme mentorship has ended.');
            }
        });
    }

    /** P9: a mentor's place in the programme ended. Their programme mentorships end and offers to them come back. */
    public function releaseMentor(Programme $programme, string $mentorId, ?User $actor): void
    {
        foreach (Member::with('mentorship')->where('programme_id', $programme->id)->where('status', Member::MATCHED)
            ->whereIn('mentorship_id', Mentorship::where('mentor_id', $mentorId)->whereIn('status', Mentorship::OPEN)->select('id'))->lockForUpdate()->get() as $member) {
            $this->mentorships->endForProgramme(Mentorship::whereKey($member->mentorship_id)->lockForUpdate()->firstOrFail(), 'mentor_left_programme', $actor);
            $mentee = User::find($member->mentee_id);
            if ($mentee !== null) {
                DB::afterCommit(fn () => $this->notices->mentorLeft($mentee, $programme));
            }
        }
        foreach (Member::where('programme_id', $programme->id)->where('status', Member::OFFERED)->where('offered_mentor_id', $mentorId)->lockForUpdate()->get() as $member) {
            $this->backToWaiting($member, 'offer_withdrawn', $actor);
        }
    }

    /** Before a mentor's account is deleted: offers waiting for them return to waiting (the column cannot go empty while offered). */
    public function returnOffers(string $mentorId, ?User $actor): void
    {
        foreach (Member::where('status', Member::OFFERED)->where('offered_mentor_id', $mentorId)->lockForUpdate()->get() as $member) {
            $this->backToWaiting($member, 'offer_withdrawn', $actor);
        }
    }

    /** The programme completes or closes: every open participant ends, waiting applications are cancelled. */
    public function endAll(Programme $programme, ?User $actor, string $mentorshipReason, string $memberStatus): void
    {
        foreach (Member::where('programme_id', $programme->id)->whereIn('status', Member::OPEN)->lockForUpdate()->get() as $member) {
            $this->endMember($member, $memberStatus, $memberStatus === Member::COMPLETED ? 'completed' : 'ended', $actor, $mentorshipReason, null, false);
        }
        foreach (Application::where('programme_id', $programme->id)->whereIn('status', Application::WAITING)->lockForUpdate()->get() as $application) {
            $this->moveApplication($application, Application::CANCELLED, 'cancelled', $actor, ['closed_at' => now()]);
        }
    }

    /** The daily round: places not confirmed in 7 days lapse; offers not answered in 7 days come back. */
    public function lapse(): int
    {
        $count = 0;
        foreach (Application::where('status', Application::ACCEPTED)->where('confirm_by', '<=', now())->orderBy('confirm_by')->limit(500)->pluck('id') as $id) {
            DB::transaction(function () use ($id, &$count) {
                $application = Application::whereKey($id)->lockForUpdate()->first();
                if ($application !== null && $application->status === Application::ACCEPTED && ! $application->confirm_by?->isFuture()) {
                    $this->moveApplication($application, Application::LAPSED, 'lapsed', null, ['closed_at' => now()]);
                    $count++;
                }
            });
        }
        $returned = [];
        foreach (Member::where('status', Member::OFFERED)->where('offer_expires_at', '<=', now())->orderBy('offer_expires_at')->limit(500)->pluck('id') as $id) {
            DB::transaction(function () use ($id, &$returned) {
                $member = Member::whereKey($id)->lockForUpdate()->first();
                if ($member !== null && $member->status === Member::OFFERED && ! $member->offer_expires_at?->isFuture()) {
                    $this->backToWaiting($member, 'offer_lapsed', null);
                    $returned[] = $member->id;
                }
            });
        }
        foreach (Member::with(['mentee', 'programme'])->whereKey($returned)->get() as $member) {
            $this->notices->waitingAgain($member, 'the mentor it was offered to did not answer in time.');
        }

        return $count + count($returned);
    }

    /* Internals -------------------------------------------------------------------------------- */

    private function own(User $applicant, string $applicationId): Application
    {
        $application = Application::whereKey($applicationId)->where('applicant_id', $applicant->id)->lockForUpdate()->first();
        abort_if($application === null, 404);

        return $application;
    }

    private function accept(Programme $programme, Application $application, ?User $actor, ?string $message): void
    {
        $this->moveApplication($application, Application::ACCEPTED, 'accepted', $actor, [
            'decided_by' => $actor?->id, 'decided_at' => now(), 'decision_message' => $message ?: null,
            'confirm_by' => now()->addDays(Application::CONFIRM_DAYS),
        ]);
    }

    /** Whether this mentor may take this participant now. $exceptOffer: the offer being accepted, not counted twice. */
    private function mayMentor(Programme $programme, User $mentor, Member $member, ?string $exceptOffer): bool
    {
        $profile = MentorProfile::where('user_id', $mentor->id)->first();
        if ($profile === null || ! in_array($profile->status, [MentorProfile::PUBLISHED, MentorProfile::PAUSED], true) || ! $mentor->hasPermission('mentorship.mentor')) {
            return false;
        }
        if (! ProgrammeMentor::where('programme_id', $programme->id)->where('user_id', $mentor->id)->where('status', ProgrammeMentor::ACTIVE)->exists()
            || ! MentorAffiliation::where('organisation_id', $programme->organisation_id)->where('user_id', $mentor->id)->where('status', MentorAffiliation::ACTIVE)->exists()) {
            return false;
        }
        if (MentorshipBlock::between($mentor->id, $member->mentee_id) || $this->mentorships->openBetween($mentor->id, $member->mentee_id)) {
            return false;
        }
        if ($this->mentorships->openCount($mentor->id) >= $profile->max_active_mentees) {
            return false;
        }
        if ($programme->per_mentor_limit !== null) {
            $inProgramme = Mentorship::where('programme_id', $programme->id)->where('mentor_id', $mentor->id)->whereIn('status', Mentorship::OPEN)->count()
                + Member::where('programme_id', $programme->id)->where('status', Member::OFFERED)->where('offered_mentor_id', $mentor->id)
                    ->when($exceptOffer, fn ($q) => $q->whereKeyNot($exceptOffer))->count();
            if ($inProgramme >= $programme->per_mentor_limit) {
                return false;
            }
        }

        return true;
    }

    private function backToWaiting(Member $member, string $event, ?User $actor): void
    {
        $from = $member->status;
        $member->forceFill(['status' => Member::WAITING, 'offered_mentor_id' => null, 'offered_at' => null, 'offer_expires_at' => null])->save();
        $this->programmes->event(Programme::findOrFail($member->programme_id), 'member', $member->id, $from, Member::WAITING, $event, $actor);
    }

    /** Ends a participant; their open programme mentorship ends with the given reason. */
    private function endMember(Member $member, string $to, string $event, ?User $actor, string $mentorshipReason, ?string $reason, bool $notifyOther = true): void
    {
        $from = $member->status;
        if ($member->status === Member::MATCHED && $member->mentorship_id !== null) {
            $mentorship = Mentorship::whereKey($member->mentorship_id)->lockForUpdate()->first();
            if ($mentorship !== null && $mentorship->isOpen()) {
                $this->mentorships->endForProgramme($mentorship, $mentorshipReason, $actor, $notifyOther);
            }
        }
        $member->forceFill(['status' => $to, 'offered_mentor_id' => null, 'offered_at' => null, 'offer_expires_at' => null,
            'ended_at' => now(), 'removal_reason' => $reason ?: null])->save();
        $programme = Programme::findOrFail($member->programme_id);
        $this->programmes->event($programme, 'member', $member->id, $from, $to, $event, $actor);
        // M7.7b (P11): a participant who is no longer in the programme leaves its upcoming sessions.
        app(ProgrammeSessions::class)->removePerson($programme, $member->mentee_id, $actor);
    }

    /** @param array<string, mixed> $fields */
    private function moveApplication(Application $application, string $to, string $event, ?User $actor, array $fields = []): void
    {
        $from = $application->status;
        $application->forceFill(['status' => $to] + $fields)->save();
        $this->programmes->event(Programme::findOrFail($application->programme_id), 'application', $application->id, $from, $to, $event, $actor);
    }
}
