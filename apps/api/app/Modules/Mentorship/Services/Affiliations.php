<?php

namespace App\Modules\Mentorship\Services;

use App\Models\User;
use App\Modules\Audit\AuditLogger;
use App\Modules\Mentorship\Models\MentorAffiliation as Affiliation;
use App\Modules\Mentorship\Models\MentorProfile;
use App\Modules\Mentorship\Models\OrganisationMemberPermission as Key;
use App\Modules\Opportunities\Models\Organisation;
use App\Modules\Opportunities\Models\OrganisationMember;
use App\Modules\Opportunities\Notifications\OpportunityNotice;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * Mentor affiliations (M7.3 §4.3, J1 to J5, D-151): an organisation that offers mentorship invites a
 * mentor; only the mentor's acceptance links them, and never makes them a member. Invitations go only to
 * accounts with the Mentor role and a mentor profile, and the organisation is told the same thing either
 * way, so it cannot learn who is registered.
 */
class Affiliations
{
    public const SENT = 'Invitation sent if this person is a YTP mentor. They will see it in their Mentor workspace.';

    public function __construct(private readonly AuditLogger $audit, private readonly OrganisationMentorship $organisations) {}

    public function invite(OrganisationMember $actor, string $email): void
    {
        $this->organisations->require($actor, Key::COORDINATOR);
        $email = mb_strtolower(trim($email));

        $invited = DB::transaction(function () use ($actor, $email) {
            $organisation = Organisation::whereKey($actor->organisation_id)->lockForUpdate()->firstOrFail();
            $this->mayInvite($organisation);

            // An invitation past its date is closed first, so a new one can be sent.
            Affiliation::where('organisation_id', $organisation->id)->where('status', Affiliation::INVITED)->where('expires_at', '<=', now())
                ->update(['status' => Affiliation::EXPIRED, 'updated_at' => now()]);
            if (Affiliation::where('organisation_id', $organisation->id)->held()->count() >= Affiliation::MAX_PER_ORGANISATION) {
                throw ValidationException::withMessages(['limit' => 'An organisation can have at most '.Affiliation::MAX_PER_ORGANISATION.' affiliated mentors, including open invitations.']);
            }

            $mentor = User::whereRaw('lower(email) = ?', [$email])->where('status', User::STATUS_ACTIVE)->first();
            $eligible = $mentor !== null && $mentor->hasPermission('mentorship.mentor') && MentorProfile::where('user_id', $mentor->id)->exists();
            if (! $eligible) {
                $this->audit->record('mentorship.affiliation.invite_not_sent', $actor->user, $organisation, metadata: ['organisation_id' => $organisation->id]);

                return null;
            }
            if (Affiliation::where('organisation_id', $organisation->id)->where('user_id', $mentor->id)->held()->exists()) {
                throw ValidationException::withMessages(['email' => 'This mentor already has an open invitation or is already affiliated.']);
            }
            $affiliation = Affiliation::create([
                'organisation_id' => $organisation->id, 'user_id' => $mentor->id, 'status' => Affiliation::INVITED,
                'invited_by' => $actor->user_id, 'invited_at' => now(), 'expires_at' => now()->addDays(Affiliation::VALID_DAYS),
            ]);
            $this->audit->record('mentorship.affiliation.invited', $actor->user, $affiliation, metadata: ['organisation_id' => $organisation->id, 'affiliation_id' => $affiliation->id]);

            return [$mentor, $organisation];
        });

        if ($invited !== null) {
            [$mentor, $organisation] = $invited;
            // Mentors have no notification list yet (M7.8): email only; the invitation shows in the Mentor workspace.
            $mentor->notify(new OpportunityNotice('mentor_affiliation_invited', 'mentor', "{$organisation->name} invites you to mentor with them",
                ["{$organisation->name} has invited you to be one of their affiliated mentors on YTP. You do not join the organisation; you can accept, decline or leave at any time.",
                    'The invitation is open for '.Affiliation::VALID_DAYS.' days.'], '/app/mentor', channels: ['mail']));
        }
    }

    public function revoke(OrganisationMember $actor, string $affiliationId): void
    {
        $this->organisations->require($actor, Key::COORDINATOR);
        $changed = Affiliation::whereKey($affiliationId)->where('organisation_id', $actor->organisation_id)->where('status', Affiliation::INVITED)
            ->update(['status' => Affiliation::REVOKED, 'ended_at' => now(), 'ended_by' => $actor->user_id, 'updated_at' => now()]);
        abort_if($changed !== 1, 404);
        $this->audit->record('mentorship.affiliation.revoked', $actor->user, $actor->organisation, metadata: ['organisation_id' => $actor->organisation_id, 'affiliation_id' => $affiliationId]);
    }

    public function endByOrganisation(OrganisationMember $actor, string $affiliationId): void
    {
        $this->organisations->require($actor, Key::COORDINATOR);
        $affiliation = DB::transaction(function () use ($actor, $affiliationId) {
            $affiliation = Affiliation::whereKey($affiliationId)->where('organisation_id', $actor->organisation_id)->where('status', Affiliation::ACTIVE)->lockForUpdate()->first();
            abort_if($affiliation === null, 404);
            $this->end($affiliation, $actor->user, 'by_organisation');

            return $affiliation;
        });
        $affiliation->user->notify(new OpportunityNotice('mentor_affiliation_ended', 'mentor', "Your affiliation with {$actor->organisation->name} has ended",
            ["{$actor->organisation->name} has ended your affiliation as one of their mentors. Your mentor profile and your own mentorships are not affected."], '/app/mentor', channels: ['mail']));
    }

    /** The mentor's invitations (open ones) and affiliations (active and past). @return Collection<int, Affiliation> */
    public function forMentor(User $user): Collection
    {
        return Affiliation::with('organisation:id,name,type,mentorship_mode,verification_status,verification_expires_at,suspended_at')
            ->where('user_id', $user->id)->whereNotIn('status', [Affiliation::REVOKED])
            ->orderByRaw("CASE status WHEN 'invited' THEN 0 WHEN 'active' THEN 1 ELSE 2 END")->orderByDesc('invited_at')->limit(50)->get();
    }

    public function accept(User $user, string $affiliationId): Affiliation
    {
        if ($user->mentorship_adult_declared_at === null) {
            throw ValidationException::withMessages(['affiliation' => 'Confirm that you are 18 or over before accepting.']);
        }
        $affiliation = DB::transaction(function () use ($user, $affiliationId) {
            User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            $affiliation = $this->openFor($user, $affiliationId);
            $organisation = Organisation::whereKey($affiliation->organisation_id)->firstOrFail();
            if ($organisation->mentorship_mode !== 'offers' || $this->organisations->blockedReason($organisation) !== null) {
                throw ValidationException::withMessages(['affiliation' => 'This organisation cannot take affiliated mentors at the moment.']);
            }
            if (Affiliation::where('user_id', $user->id)->where('status', Affiliation::ACTIVE)->count() >= Affiliation::MAX_PER_MENTOR) {
                throw ValidationException::withMessages(['limit' => 'You can be affiliated with at most '.Affiliation::MAX_PER_MENTOR.' organisations. Leave one first.']);
            }
            $affiliation->forceFill(['status' => Affiliation::ACTIVE, 'responded_at' => now()])->save();
            $this->audit->record('mentorship.affiliation.accepted', $user, $affiliation, metadata: ['organisation_id' => $organisation->id, 'affiliation_id' => $affiliation->id]);

            return $affiliation;
        });
        $this->tellCoordinators($affiliation, 'mentor_affiliation_accepted', "{$user->full_name} accepted your mentor invitation",
            "{$user->full_name} is now one of your organisation's affiliated mentors.");

        return $affiliation;
    }

    public function decline(User $user, string $affiliationId): void
    {
        $affiliation = DB::transaction(function () use ($user, $affiliationId) {
            $affiliation = $this->openFor($user, $affiliationId);
            $affiliation->forceFill(['status' => Affiliation::DECLINED, 'responded_at' => now()])->save();
            $this->audit->record('mentorship.affiliation.declined', $user, $affiliation, metadata: ['organisation_id' => $affiliation->organisation_id, 'affiliation_id' => $affiliation->id]);

            return $affiliation;
        });
        $this->tellCoordinators($affiliation, 'mentor_affiliation_declined', "{$user->full_name} declined your mentor invitation",
            "{$user->full_name} declined the invitation to be one of your organisation's affiliated mentors.");
    }

    public function leave(User $user, string $affiliationId): void
    {
        $affiliation = DB::transaction(function () use ($user, $affiliationId) {
            $affiliation = Affiliation::whereKey($affiliationId)->where('user_id', $user->id)->where('status', Affiliation::ACTIVE)->lockForUpdate()->first();
            abort_if($affiliation === null, 404);
            $this->end($affiliation, $user, 'by_mentor');

            return $affiliation;
        });
        $this->tellCoordinators($affiliation, 'mentor_affiliation_ended', "{$user->full_name} is no longer one of your mentors",
            "{$user->full_name} has ended their affiliation with your organisation.");
    }

    public function show(User $user, string $affiliationId, bool $show): Affiliation
    {
        $affiliation = Affiliation::whereKey($affiliationId)->where('user_id', $user->id)->where('status', Affiliation::ACTIVE)->first();
        abort_if($affiliation === null, 404);
        if ($affiliation->show_on_profile !== $show) {
            $affiliation->forceFill(['show_on_profile' => $show])->save();
            $this->audit->record('mentorship.affiliation.visibility_changed', $user, $affiliation, ['show_on_profile' => ! $show], ['show_on_profile' => $show]);
        }

        return $affiliation;
    }

    /** Losing the Mentor role ends active affiliations and withdraws open invitations (M7.3 §4.3). */
    public function endForRoleLoss(string $userId, ?User $actor): void
    {
        foreach (Affiliation::where('user_id', $userId)->whereIn('status', [Affiliation::ACTIVE, Affiliation::INVITED])->lockForUpdate()->get() as $affiliation) {
            if ($affiliation->status === Affiliation::INVITED) {
                $affiliation->forceFill(['status' => Affiliation::REVOKED, 'ended_at' => now(), 'ended_by' => $actor?->id, 'end_reason' => 'role_removed'])->save();
                $this->audit->record('mentorship.affiliation.revoked', $actor, $affiliation, metadata: ['affiliation_id' => $affiliation->id, 'reason' => 'role_removed']);
            } else {
                $this->end($affiliation, $actor, 'role_removed');
            }
        }
    }

    /** Invitations past their date are marked expired (daily). */
    public function expire(): int
    {
        return Affiliation::where('status', Affiliation::INVITED)->where('expires_at', '<=', now())->update(['status' => Affiliation::EXPIRED, 'updated_at' => now()]);
    }

    private function mayInvite(Organisation $organisation): void
    {
        if ($organisation->mentorship_mode !== 'offers') {
            throw ValidationException::withMessages(['email' => 'Only an organisation that offers mentorship can invite mentors.']);
        }
        if ($reason = $this->organisations->blockedReason($organisation)) {
            throw ValidationException::withMessages(['email' => $reason]);
        }
    }

    private function openFor(User $user, string $affiliationId): Affiliation
    {
        $affiliation = Affiliation::whereKey($affiliationId)->where('user_id', $user->id)->lockForUpdate()->first();
        abort_if($affiliation === null || ! $affiliation->isOpenInvitation(), 404);

        return $affiliation;
    }

    private function end(Affiliation $affiliation, ?User $actor, string $reason): void
    {
        $affiliation->forceFill(['status' => Affiliation::ENDED, 'ended_at' => now(), 'ended_by' => $actor?->id, 'end_reason' => $reason])->save();
        $this->audit->record('mentorship.affiliation.ended', $actor, $affiliation, metadata: ['organisation_id' => $affiliation->organisation_id, 'affiliation_id' => $affiliation->id, 'reason' => $reason]);
    }

    /** Coordinators of the organisation, or its owners when it has none, in the Employer workspace. */
    private function tellCoordinators(Affiliation $affiliation, string $kind, string $subject, string $line): void
    {
        $members = OrganisationMember::with('user')->where('organisation_id', $affiliation->organisation_id)
            ->whereIn('id', Key::where('permission', Key::COORDINATOR)->select('organisation_member_id'))->get();
        if ($members->isEmpty()) {
            $members = OrganisationMember::with('user')->where('organisation_id', $affiliation->organisation_id)->where('role', OrganisationMember::OWNER)->get();
        }
        Notification::send($members->pluck('user')->filter(), new OpportunityNotice($kind, 'employer', $subject, [$line],
            "/app/employer/organisations/{$affiliation->organisation_id}/mentorship"));
    }
}
