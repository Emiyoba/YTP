<?php

namespace App\Modules\Mentorship\Services;

use App\Models\User;
use App\Modules\Audit\AuditLogger;
use App\Modules\Entitlements\Services\Entitlements;
use App\Modules\Mentorship\Models\MentorAffiliation;
use App\Modules\Mentorship\Models\MentorProfile;
use App\Modules\Mentorship\Models\Mentorship;
use App\Modules\Mentorship\Models\MentorshipBlock;
use App\Modules\Mentorship\Models\MentorshipRequest as Req;
use App\Modules\Mentorship\Models\MentorshipRequestEvent;
use App\Modules\Mentorship\Models\MentorTopic;
use App\Modules\Mentorship\Models\OrganisationMemberPermission as Key;
use App\Modules\Mentorship\Models\OrganisationMentorshipProfile;
use App\Modules\Opportunities\Models\Organisation;
use App\Modules\Opportunities\Models\OrganisationMember;
use App\Modules\Talent\Models\TalentProfile;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Mentorship requests (M7.4 §4.3, K1 to K7, D-156).
 *  - to a mentor: pending → accepted (starts a mentorship), declined, withdrawn, expired (7 days, H13);
 *  - to an organisation (K2): pending → offered to one affiliated mentor → accepted; the mentor declining,
 *    or the offer lapsing, returns it to the coordinators; it ends 21 days after it was sent;
 *  - cancelled by a block (K5), a removed Mentor role (K7) or a deleted account.
 * Limits (K3): 3 waiting per mentee, 10 per mentor, 50 per organisation, and the person limit
 * `mentorship.requests` (10 a month free) through the entitlements service. Capacity is checked under a
 * lock on the mentor profile, so two acceptances never pass `max_active_mentees`.
 */
class MentorshipRequests
{
    /** Said for every mentor who cannot take this request, so a block or a full list is never revealed. */
    public const NOT_TAKING = 'This mentor is not taking requests right now.';

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly Entitlements $entitlements,
        private readonly Mentorships $mentorships,
        private readonly OrganisationMentorship $organisations,
        private readonly MentorshipNotices $notices,
    ) {}

    /* Reading ---------------------------------------------------------------------------------- */

    /** Requests waiting for this mentor: sent to them, or offered to them by an organisation. */
    public function waitingForMentor(string $mentorId): int
    {
        return Req::waiting()->where(fn ($q) => $q->where('mentor_id', $mentorId)
            ->orWhere(fn ($o) => $o->where('status', Req::OFFERED)->where('offered_mentor_id', $mentorId)))->count();
    }

    /** accepting, full (no free place or 10 waiting) or not_accepting. */
    public function availability(MentorProfile $profile): string
    {
        if (! $profile->accepting_mentees || $profile->status !== MentorProfile::PUBLISHED) {
            return 'not_accepting';
        }
        if ($this->mentorships->openCount($profile->user_id) >= $profile->max_active_mentees
            || $this->waitingForMentor($profile->user_id) >= Req::MAX_WAITING_PER_MENTOR) {
            return 'full';
        }

        return 'accepting';
    }

    /** How many requests this person may still send this month (K3). */
    public function monthlyLeft(User $mentee): int
    {
        $sent = Req::where('mentee_id', $mentee->id)->where('created_at', '>', $this->entitlements->windowStart(Req::FEATURE))->count();

        return $this->entitlements->remaining($mentee, Req::FEATURE, $sent);
    }

    /** @return array<string, int> */
    public function limitsFor(User $mentee): array
    {
        return [
            'waiting' => Req::waiting()->where('mentee_id', $mentee->id)->count(),
            'max_waiting' => Req::MAX_WAITING_PER_MENTEE,
            'month_left' => $this->monthlyLeft($mentee),
            'month_limit' => $this->entitlements->limit($mentee, Req::FEATURE),
        ];
    }

    /** @return Collection<int, Req> */
    public function sentBy(User $mentee): Collection
    {
        return Req::with(['mentor:id,first_name,last_name', 'organisation:id,name', 'topics'])->where('mentee_id', $mentee->id)
            ->orderByRaw("CASE WHEN status IN ('pending', 'offered') THEN 0 ELSE 1 END")->orderByDesc('created_at')->orderByDesc('id')->limit(100)->get();
    }

    /** Requests sent to this mentor or offered to them. @return Collection<int, Req> */
    public function receivedBy(User $mentor): Collection
    {
        return Req::with(['mentee:id,first_name,last_name', 'organisation:id,name', 'topics'])
            ->where(fn ($q) => $q->where('mentor_id', $mentor->id)->orWhere('offered_mentor_id', $mentor->id))
            ->orderByRaw("CASE WHEN status IN ('pending', 'offered') THEN 0 ELSE 1 END")->orderByDesc('created_at')->orderByDesc('id')->limit(100)->get();
    }

    /** A request the mentor may open: sent to them, or offered to them (now or when they accepted it). */
    public function forMentor(User $mentor, string $requestId): Req
    {
        $request = Req::with(['mentee', 'organisation', 'topics'])->whereKey($requestId)
            ->where(fn ($q) => $q->where('mentor_id', $mentor->id)->orWhere('offered_mentor_id', $mentor->id))->first();
        abort_if($request === null, 404);

        return $request;
    }

    /** May this mentor see the shared talent profile now? While the request waits for them, or while their mentorship from it is open. */
    public function mentorMaySeeProfile(User $mentor, Req $request): bool
    {
        if (! $request->share_talent_profile) {
            return false;
        }
        if ($request->isWaiting()) {
            return $request->status === Req::PENDING ? $request->mentor_id === $mentor->id : $request->offered_mentor_id === $mentor->id;
        }

        return $request->status === Req::ACCEPTED
            && Mentorship::where('request_id', $request->id)->where('mentor_id', $mentor->id)->whereIn('status', Mentorship::OPEN)->exists();
    }

    /** @return Collection<int, Req> an organisation's requests, for coordinators */
    public function forOrganisation(OrganisationMember $member): Collection
    {
        $this->organisations->require($member, Key::COORDINATOR);

        return Req::with(['mentee:id,first_name,last_name', 'offeredMentor:id,first_name,last_name', 'topics'])->where('organisation_id', $member->organisation_id)
            ->orderByRaw("CASE WHEN status IN ('pending', 'offered') THEN 0 ELSE 1 END")->orderByDesc('created_at')->orderByDesc('id')->limit(100)->get();
    }

    public function organisationRequest(OrganisationMember $member, string $requestId): Req
    {
        $this->organisations->require($member, Key::COORDINATOR);
        $request = Req::with(['mentee', 'offeredMentor', 'topics', 'organisation'])->whereKey($requestId)->where('organisation_id', $member->organisation_id)->first();
        abort_if($request === null, 404);

        return $request;
    }

    /**
     * Affiliated mentors a coordinator may offer this request to: active affiliation, Mentor role, a
     * published profile, a free place, and no block with the mentee.
     *
     * @return Collection<int, MentorProfile>
     */
    public function offerableMentors(Req $request): Collection
    {
        $userIds = MentorAffiliation::where('organisation_id', $request->organisation_id)->where('status', MentorAffiliation::ACTIVE)
            ->where('user_id', '<>', $request->mentee_id)->whereNotIn('user_id', MentorshipBlock::hiddenFrom($request->mentee_id))->pluck('user_id');

        return MentorProfile::with('user')->whereIn('user_id', $userIds)->where('status', MentorProfile::PUBLISHED)->get()
            ->filter(fn (MentorProfile $p) => $p->user->status === User::STATUS_ACTIVE && $p->user->hasPermission('mentorship.mentor')
                && $this->mentorships->openCount($p->user_id) < $p->max_active_mentees
                && ! $this->mentorships->openBetween($p->user_id, $request->mentee_id))
            ->sortBy(fn (MentorProfile $p) => $p->user->full_name)->values();
    }

    /* The mentee ------------------------------------------------------------------------------- */

    /**
     * @param  array{mentor_profile_id?: ?string, organisation_id?: ?string, objectives: string, message?: ?string, background?: ?string, frequency: string, duration_months: int, share_talent_profile?: bool, topics: list<string>}  $data
     */
    public function send(User $mentee, array $data): Req
    {
        if ($mentee->mentorship_adult_declared_at === null) {
            throw ValidationException::withMessages(['request' => 'Confirm that you are 18 or over before asking for mentorship.']);
        }
        $topics = array_values(array_unique($data['topics']));
        if (count($topics) < 1 || count($topics) > Req::MAX_TOPICS) {
            throw ValidationException::withMessages(['topics' => 'Choose 1 to '.Req::MAX_TOPICS.' topics.']);
        }
        if (MentorTopic::whereKey($topics)->where('status', MentorTopic::ACTIVE)->count() !== count($topics)) {
            throw ValidationException::withMessages(['topics' => 'One of the topics chosen is not available. Reload the page and choose again.']);
        }
        $share = (bool) ($data['share_talent_profile'] ?? false);
        if ($share && ! TalentProfile::where('user_id', $mentee->id)->exists()) {
            throw ValidationException::withMessages(['share_talent_profile' => 'You have no YTP profile to share. Leave this box unticked.']);
        }

        try {
            $request = DB::transaction(function () use ($mentee, $data, $topics, $share) {
                User::whereKey($mentee->id)->lockForUpdate()->firstOrFail();
                $this->expire($mentee->id);
                if (Req::waiting()->where('mentee_id', $mentee->id)->count() >= Req::MAX_WAITING_PER_MENTEE) {
                    throw ValidationException::withMessages(['request' => 'You already have '.Req::MAX_WAITING_PER_MENTEE.' requests waiting for an answer. Wait for one, or withdraw one, first.']);
                }
                if ($this->monthlyLeft($mentee) === 0) {
                    $limit = $this->entitlements->limit($mentee, Req::FEATURE);
                    throw ValidationException::withMessages(['request' => "You have sent {$limit} mentorship requests this month, the most allowed. You can send more next month."]);
                }

                $target = isset($data['mentor_profile_id']) ? $this->lockMentorTarget($mentee, $data['mentor_profile_id']) : $this->lockOrganisationTarget($mentee, (string) $data['organisation_id']);
                $days = Req::WAIT_DAYS;
                $request = Req::create([
                    'mentee_id' => $mentee->id,
                    'mentor_id' => $target['mentor_id'] ?? null,
                    'organisation_id' => $target['organisation_id'] ?? null,
                    'status' => Req::PENDING,
                    'objectives' => $data['objectives'],
                    'message' => ($data['message'] ?? null) ?: null,
                    'background' => ($data['background'] ?? null) ?: null,
                    'frequency' => $data['frequency'],
                    'duration_months' => $data['duration_months'],
                    'share_talent_profile' => $share,
                    'expires_at' => now()->addDays($days),
                ]);
                $request->topics()->sync($topics);
                $this->event($request, null, Req::PENDING, 'sent', $mentee);
                $this->audit->record('mentorship.request.sent', $mentee, $request, metadata: [
                    'request_id' => $request->id, 'to' => $request->toOrganisation() ? 'organisation' : 'mentor', 'organisation_id' => $request->organisation_id,
                ]);

                return $request;
            });
        } catch (QueryException $e) {
            if (str_contains($e->getMessage(), 'mentorship_requests_one_waiting')) {
                throw ValidationException::withMessages(['request' => 'You already have a request waiting with them.']);
            }
            throw $e;
        }
        $this->notices->requestSent($request->load(['mentee', 'mentor', 'organisation']));

        return $request;
    }

    public function withdraw(User $mentee, string $requestId): Req
    {
        return DB::transaction(function () use ($mentee, $requestId) {
            $request = Req::whereKey($requestId)->where('mentee_id', $mentee->id)->lockForUpdate()->first();
            abort_if($request === null || ! $request->isWaiting(), 404);
            $this->move($request, Req::WITHDRAWN, 'withdrawn', $mentee, ['responded_at' => now(), 'offered_mentor_id' => null]);

            return $request;
        });
    }

    /* The mentor ------------------------------------------------------------------------------- */

    public function accept(User $mentor, string $requestId): Mentorship
    {
        [$request, $mentorship] = DB::transaction(function () use ($mentor, $requestId) {
            // The mentor profile row serialises acceptances for the capacity check (§4.3).
            $profile = MentorProfile::where('user_id', $mentor->id)->lockForUpdate()->first();
            $request = Req::whereKey($requestId)->lockForUpdate()->first();
            $mine = $request !== null && $request->isWaiting()
                && (($request->status === Req::PENDING && $request->mentor_id === $mentor->id)
                    || ($request->status === Req::OFFERED && $request->offered_mentor_id === $mentor->id));
            abort_if(! $mine, 404);
            if ($profile === null || in_array($profile->status, [MentorProfile::HIDDEN, MentorProfile::ARCHIVED, MentorProfile::DRAFT], true)) {
                throw ValidationException::withMessages(['request' => 'Your mentor profile must be published (or paused) to accept requests.']);
            }
            if (MentorshipBlock::between($mentor->id, $request->mentee_id)) {
                throw ValidationException::withMessages(['request' => 'This request can no longer be accepted.']);
            }
            if ($request->toOrganisation() && ! MentorAffiliation::where('organisation_id', $request->organisation_id)->where('user_id', $mentor->id)->where('status', MentorAffiliation::ACTIVE)->exists()) {
                throw ValidationException::withMessages(['request' => 'You are no longer affiliated with this organisation.']);
            }
            if ($this->mentorships->openBetween($mentor->id, $request->mentee_id)) {
                throw ValidationException::withMessages(['request' => 'You already mentor this person.']);
            }
            if ($this->mentorships->openCount($mentor->id) >= $profile->max_active_mentees) {
                throw ValidationException::withMessages(['request' => "All your {$profile->max_active_mentees} places are taken. End a mentorship or raise your capacity first."]);
            }
            $this->move($request, Req::ACCEPTED, 'accepted', $mentor, ['responded_at' => now()]);
            $mentorship = $this->mentorships->start($request, $mentor->id, $mentor);

            return [$request, $mentorship];
        });
        $this->notices->accepted($request->load(['mentee', 'organisation']), $mentorship->load('mentor'));

        return $mentorship;
    }

    /** A request sent to the mentor is declined; an organisation's offer goes back to its coordinators. */
    public function decline(User $mentor, string $requestId, ?string $message): Req
    {
        $request = DB::transaction(function () use ($mentor, $requestId, $message) {
            $request = Req::whereKey($requestId)->lockForUpdate()->first();
            abort_if($request === null || ! $request->isWaiting(), 404);
            if ($request->status === Req::PENDING && $request->mentor_id === $mentor->id) {
                $this->move($request, Req::DECLINED, 'declined', $mentor, ['responded_at' => now(), 'decline_message' => $message ?: null]);
            } elseif ($request->status === Req::OFFERED && $request->offered_mentor_id === $mentor->id) {
                $this->returnToOrganisation($request, 'offer_declined', $mentor);
            } else {
                abort(404);
            }

            return $request;
        });
        $request->load(['mentee', 'mentor', 'organisation']);
        if ($request->status === Req::DECLINED) {
            $this->notices->declined($request);
        } else {
            $this->notices->offerReturned($request, 'the mentor it was offered to declined it.');
        }

        return $request;
    }

    /* The organisation's coordinators ---------------------------------------------------------- */

    public function offer(OrganisationMember $member, string $requestId, string $mentorProfileId): Req
    {
        $this->organisations->require($member, Key::COORDINATOR);
        $request = DB::transaction(function () use ($member, $requestId, $mentorProfileId) {
            $profile = MentorProfile::whereKey($mentorProfileId)->lockForUpdate()->first();
            $request = Req::whereKey($requestId)->where('organisation_id', $member->organisation_id)->lockForUpdate()->first();
            abort_if($request === null, 404);
            if ($request->status !== Req::PENDING || ! $request->isWaiting()) {
                throw ValidationException::withMessages(['request' => 'Only a request waiting with your organisation can be offered to a mentor.']);
            }
            if ($profile === null || ! $this->offerableMentors($request)->contains('id', $profile->id)) {
                throw ValidationException::withMessages(['mentor_profile_id' => 'Choose one of your affiliated mentors who has a free place.']);
            }
            $this->move($request, Req::OFFERED, 'offered', $member->user, [
                'offered_mentor_id' => $profile->user_id, 'offered_at' => now(), 'expires_at' => $this->nextWait($request),
            ]);

            return $request;
        });
        $this->notices->offered($request->load(['mentee', 'organisation', 'offeredMentor']));

        return $request;
    }

    public function declineForOrganisation(OrganisationMember $member, string $requestId, ?string $message): Req
    {
        $this->organisations->require($member, Key::COORDINATOR);
        $request = DB::transaction(function () use ($member, $requestId, $message) {
            $request = Req::whereKey($requestId)->where('organisation_id', $member->organisation_id)->lockForUpdate()->first();
            abort_if($request === null, 404);
            if ($request->status !== Req::PENDING || ! $request->isWaiting()) {
                throw ValidationException::withMessages(['request' => 'Only a request waiting with your organisation can be declined. Wait for the mentor it was offered to.']);
            }
            $this->move($request, Req::DECLINED, 'declined', $member->user, ['responded_at' => now(), 'decline_message' => $message ?: null]);

            return $request;
        });
        $this->notices->declined($request->load(['mentee', 'organisation']));

        return $request;
    }

    /* Ending without an answer ----------------------------------------------------------------- */

    /**
     * The daily round (also run for one mentee before they send): waits that are over. A lapsed offer
     * returns to the coordinators unless the request's 21 days are over.
     */
    public function expire(?string $menteeId = null): int
    {
        $lapsed = Req::whereIn('status', Req::WAITING)->where('expires_at', '<=', now())
            ->when($menteeId, fn ($q) => $q->where('mentee_id', $menteeId))->orderBy('expires_at')->limit(500)->pluck('id');
        $expired = [];
        $returned = [];
        foreach ($lapsed as $id) {
            DB::transaction(function () use ($id, &$expired, &$returned) {
                $request = Req::whereKey($id)->lockForUpdate()->first();
                if ($request === null || ! in_array($request->status, Req::WAITING, true) || $request->expires_at->isFuture()) {
                    return;
                }
                if ($request->status === Req::OFFERED && $request->finalDeadline()->isFuture()) {
                    $this->returnToOrganisation($request, 'offer_lapsed', null);
                    $returned[] = $request->id;

                    return;
                }
                $this->move($request, Req::EXPIRED, 'expired', null, ['offered_mentor_id' => null]);
                $expired[] = $request->id;
            });
        }
        foreach (Req::with(['mentee', 'mentor', 'organisation'])->whereKey($expired)->get() as $request) {
            $this->notices->expired($request);
        }
        foreach (Req::with(['mentee', 'organisation'])->whereKey($returned)->get() as $request) {
            $this->notices->offerReturned($request, 'the mentor it was offered to did not answer in time.');
        }

        return count($expired) + count($returned);
    }

    /** K5: waiting requests between the two people are cancelled; an offer to the blocked mentor goes back to the organisation. */
    public function cancelForBlock(User $blocker, string $otherId): void
    {
        $rows = Req::whereIn('status', Req::WAITING)->where(fn ($q) => $q
            ->where(fn ($a) => $a->where('mentee_id', $blocker->id)->where(fn ($t) => $t->where('mentor_id', $otherId)->orWhere('offered_mentor_id', $otherId)))
            ->orWhere(fn ($b) => $b->where('mentee_id', $otherId)->where(fn ($t) => $t->where('mentor_id', $blocker->id)->orWhere('offered_mentor_id', $blocker->id))))
            ->lockForUpdate()->get();
        foreach ($rows as $request) {
            if ($request->toOrganisation()) {
                $this->returnToOrganisation($request, 'offer_withdrawn', $blocker);
            } else {
                $this->move($request, Req::CANCELLED, 'cancelled', $blocker, ['cancel_reason' => 'blocked']);
            }
        }
    }

    /** K7: requests waiting for a person who lost the Mentor role are cancelled; offers to them go back. */
    public function cancelForRoleLoss(string $mentorId, ?User $actor): void
    {
        foreach (Req::where('mentor_id', $mentorId)->where('status', Req::PENDING)->lockForUpdate()->get() as $request) {
            $this->move($request, Req::CANCELLED, 'cancelled', $actor, ['cancel_reason' => 'role_removed']);
        }
        $this->returnOffers($mentorId, $actor, 'the mentor it was offered to can no longer mentor on YTP.');
    }

    /** Before a mentor's account is deleted: requests waiting for them are cancelled; the mentee keeps the record. */
    public function cancelForDeletedMentor(string $mentorId, ?User $actor): void
    {
        foreach (Req::where('mentor_id', $mentorId)->where('status', Req::PENDING)->lockForUpdate()->get() as $request) {
            $this->move($request, Req::CANCELLED, 'cancelled', $actor, ['cancel_reason' => 'account_changed']);
        }
    }

    /** Offers waiting for this person go back to their organisations' coordinators. */
    public function returnOffers(string $mentorId, ?User $actor, string $why): void
    {
        $returned = [];
        foreach (Req::where('offered_mentor_id', $mentorId)->where('status', Req::OFFERED)->lockForUpdate()->get() as $request) {
            $this->returnToOrganisation($request, 'offer_withdrawn', $actor);
            $returned[] = $request->id;
        }
        foreach (Req::with(['mentee', 'organisation'])->whereKey($returned)->get() as $request) {
            $this->notices->offerReturned($request, $why);
        }
    }

    /* Internals -------------------------------------------------------------------------------- */

    /** @return array{mentor_id: string} */
    private function lockMentorTarget(User $mentee, string $profileId): array
    {
        $profile = MentorProfile::with('user')->whereKey($profileId)->lockForUpdate()->first();
        abort_if($profile === null || $profile->user_id === $mentee->id || $profile->status !== MentorProfile::PUBLISHED || ! $profile->discoverable, 404);
        $mentor = $profile->user;
        abort_if($mentor->status !== User::STATUS_ACTIVE || ! $mentor->hasPermission('mentorship.mentor'), 404);
        if (MentorshipBlock::between($mentee->id, $mentor->id) || $this->availability($profile) !== 'accepting') {
            throw ValidationException::withMessages(['request' => self::NOT_TAKING]);
        }
        if ($this->mentorships->openBetween($mentor->id, $mentee->id)) {
            throw ValidationException::withMessages(['request' => 'This person is already your mentor.']);
        }
        if (Req::waiting()->where('mentee_id', $mentee->id)->where('mentor_id', $mentor->id)->exists()) {
            throw ValidationException::withMessages(['request' => 'You already have a request waiting with them.']);
        }

        return ['mentor_id' => $mentor->id];
    }

    /** @return array{organisation_id: string} */
    private function lockOrganisationTarget(User $mentee, string $organisationId): array
    {
        $organisation = Organisation::whereKey($organisationId)->lockForUpdate()->first();
        abort_if($organisation === null, 404);
        $profile = OrganisationMentorshipProfile::where('organisation_id', $organisation->id)->first();
        abort_if(! $this->organisations->visible($organisation, $profile), 404);
        if ($organisation->mentorship_mode !== 'offers') {
            throw ValidationException::withMessages(['request' => 'This organisation supports mentorship but does not take requests.']);
        }
        if (Req::waiting()->where('organisation_id', $organisation->id)->count() >= Req::MAX_WAITING_PER_ORGANISATION) {
            throw ValidationException::withMessages(['request' => 'This organisation is not taking requests right now. Try again later.']);
        }
        if (Req::waiting()->where('mentee_id', $mentee->id)->where('organisation_id', $organisation->id)->exists()) {
            throw ValidationException::withMessages(['request' => 'You already have a request waiting with them.']);
        }

        return ['organisation_id' => $organisation->id];
    }

    /** The next 7-day wait of an organisation request, never past its 21 days. */
    private function nextWait(Req $request): Carbon
    {
        $next = now()->addDays(Req::WAIT_DAYS);

        return $next->lessThan($request->finalDeadline()) ? $next : $request->finalDeadline();
    }

    private function returnToOrganisation(Req $request, string $event, ?User $actor): void
    {
        $wait = $this->nextWait($request);
        if ($wait->isPast()) {
            $this->move($request, Req::EXPIRED, 'expired', $actor, ['offered_mentor_id' => null]);

            return;
        }
        $this->move($request, Req::PENDING, $event, $actor, ['offered_mentor_id' => null, 'offered_at' => null, 'expires_at' => $wait]);
    }

    /** @param array<string, mixed> $fields */
    private function move(Req $request, string $to, string $event, ?User $actor, array $fields = []): void
    {
        $from = $request->status;
        $request->forceFill(['status' => $to] + $fields)->save();
        $this->event($request, $from, $to, $event, $actor);
        $this->audit->record("mentorship.request.{$event}", $actor, $request, ['status' => $from], ['status' => $to], ['request_id' => $request->id]);
    }

    private function event(Req $request, ?string $from, string $to, string $event, ?User $actor): void
    {
        MentorshipRequestEvent::create(['mentorship_request_id' => $request->id, 'from_status' => $from, 'to_status' => $to, 'event' => $event, 'actor_id' => $actor?->id]);
    }
}
