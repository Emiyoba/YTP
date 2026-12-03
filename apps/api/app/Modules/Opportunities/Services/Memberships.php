<?php

namespace App\Modules\Opportunities\Services;

use App\Models\User;
use App\Modules\Audit\AuditLogger;
use App\Modules\Opportunities\Models\Organisation;
use App\Modules\Opportunities\Models\OrganisationInvitation;
use App\Modules\Opportunities\Models\OrganisationMember;
use App\Modules\Opportunities\Notifications\OrganisationInvitationNotification;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Organisation membership (M3.1, D-102): owners invite people by email address; the person signed in
 * with that verified address accepts or declines. Owners change roles and remove members; anyone can
 * leave. The last owner can never leave or be removed (also a database guard).
 */
class Memberships
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function invite(User $owner, Organisation $organisation, string $email, string $role): OrganisationInvitation
    {
        $email = mb_strtolower(trim($email));

        $invitation = DB::transaction(function () use ($owner, $organisation, $email, $role) {
            Organisation::whereKey($organisation->id)->lockForUpdate()->firstOrFail();
            if (OrganisationMember::where('organisation_id', $organisation->id)->whereHas('user', fn ($q) => $q->where('email', $email))->exists()) {
                throw ValidationException::withMessages(['email' => 'This person is already a member of the organisation.']);
            }
            // An expired invitation to the same address is closed so a new one can be sent.
            OrganisationInvitation::where('organisation_id', $organisation->id)->where('email', $email)->open()
                ->where('expires_at', '<=', now())->update(['revoked_at' => now()]);
            if (OrganisationInvitation::where('organisation_id', $organisation->id)->where('email', $email)->open()->exists()) {
                throw ValidationException::withMessages(['email' => 'An invitation to this address is already waiting.']);
            }
            $used = OrganisationMember::where('organisation_id', $organisation->id)->count()
                + OrganisationInvitation::where('organisation_id', $organisation->id)->pending()->count();
            if ($used >= Organisation::MAX_MEMBERS) {
                throw ValidationException::withMessages(['limit' => 'An organisation can have at most '.Organisation::MAX_MEMBERS.' members, including open invitations.']);
            }
            $invitation = OrganisationInvitation::create([
                'organisation_id' => $organisation->id, 'email' => $email, 'role' => $role,
                'invited_by' => $owner->id, 'expires_at' => now()->addDays(OrganisationInvitation::VALID_DAYS),
            ]);
            $this->audit->record('organisation.member_invited', $owner, $organisation, metadata: ['organisation_id' => $organisation->id, 'invitation_id' => $invitation->id, 'role' => $role]);

            return $invitation;
        });

        try {
            Notification::route('mail', $email)->notify(new OrganisationInvitationNotification($organisation->name, $owner->full_name, $role));
        } catch (Throwable $e) {
            // The invitation stands and is visible to the invitee when they sign in.
            Log::warning('Organisation invitation email could not be queued', ['invitation_id' => $invitation->id, 'error' => $e::class]);
        }

        return $invitation;
    }

    public function revoke(User $owner, Organisation $organisation, string $invitationId): void
    {
        $changed = OrganisationInvitation::whereKey($invitationId)->where('organisation_id', $organisation->id)->open()->update(['revoked_at' => now()]);
        abort_if($changed !== 1, 404);
        $this->audit->record('organisation.invitation_revoked', $owner, $organisation, metadata: ['organisation_id' => $organisation->id, 'invitation_id' => $invitationId]);
    }

    /** An invitation addressed to the signed-in person's verified email address, still pending; otherwise 404. */
    public function invitationFor(User $user, string $invitationId): OrganisationInvitation
    {
        $invitation = OrganisationInvitation::with('organisation')->whereKey($invitationId)->where('email', mb_strtolower($user->email))->pending()->first();
        abort_if($invitation === null || $user->email_verified_at === null, 404);

        return $invitation;
    }

    public function accept(User $user, string $invitationId): OrganisationMember
    {
        if (! $user->hasPermission('workspace.employer.access')) {
            abort(403, 'You need the Employer role to join an organisation. Apply for it in your account settings first.');
        }

        return DB::transaction(function () use ($user, $invitationId) {
            $invitation = OrganisationInvitation::whereKey($invitationId)->lockForUpdate()->first();
            abort_if($invitation === null || $invitation->email !== mb_strtolower($user->email) || $user->email_verified_at === null
                || $invitation->accepted_at || $invitation->declined_at || $invitation->revoked_at || $invitation->expires_at->isPast(), 404);
            User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            if (OrganisationMember::where('user_id', $user->id)->count() >= Organisation::MAX_PER_USER) {
                throw ValidationException::withMessages(['limit' => 'You can belong to at most '.Organisation::MAX_PER_USER.' organisations.']);
            }
            if (OrganisationMember::where('organisation_id', $invitation->organisation_id)->where('user_id', $user->id)->exists()) {
                throw ValidationException::withMessages(['invitation' => 'You are already a member of this organisation.']);
            }
            $invitation->forceFill(['accepted_at' => now()])->save();
            $member = OrganisationMember::create([
                'organisation_id' => $invitation->organisation_id, 'user_id' => $user->id, 'role' => $invitation->role,
                'invited_by' => $invitation->invited_by, 'joined_at' => now(),
            ]);
            $this->audit->record('organisation.member_joined', $user, $member->organisation, metadata: [
                'organisation_id' => $invitation->organisation_id, 'invitation_id' => $invitation->id, 'member_id' => $member->id, 'role' => $member->role,
            ]);

            return $member;
        });
    }

    public function decline(User $user, string $invitationId): void
    {
        $invitation = $this->invitationFor($user, $invitationId);
        $invitation->forceFill(['declined_at' => now()])->save();
        $this->audit->record('organisation.invitation_declined', $user, $invitation->organisation, metadata: ['organisation_id' => $invitation->organisation_id, 'invitation_id' => $invitation->id]);
    }

    public function changeRole(User $owner, Organisation $organisation, string $memberId, string $role): OrganisationMember
    {
        $member = $this->member($organisation, $memberId);
        if ($member->role === $role) {
            return $member;
        }
        $from = $member->role;
        $this->guarded(fn () => $member->forceFill(['role' => $role])->save());
        $this->audit->record('organisation.member_role_changed', $owner, $organisation, metadata: [
            'organisation_id' => $organisation->id, 'member_id' => $member->id, 'from' => $from, 'to' => $role,
        ]);

        return $member->fresh();
    }

    /** An owner removes a member, or a member leaves (removing themselves). */
    public function remove(User $actor, Organisation $organisation, string $memberId): void
    {
        // A membership row, never the person's account.
        $membership = $this->member($organisation, $memberId);
        $leaving = $membership->user_id === $actor->id;
        $this->guarded(fn () => OrganisationMember::whereKey($membership->id)->delete());
        $this->audit->record($leaving ? 'organisation.member_left' : 'organisation.member_removed', $actor, $organisation, metadata: [
            'organisation_id' => $organisation->id, 'member_id' => $membership->id, 'role' => $membership->role,
        ]);
    }

    private function member(Organisation $organisation, string $memberId): OrganisationMember
    {
        $member = OrganisationMember::whereKey($memberId)->where('organisation_id', $organisation->id)->first();
        abort_if($member === null, 404);

        return $member;
    }

    /** Runs a change in a transaction and turns the last-owner guard into a clear 422. */
    private function guarded(callable $change): void
    {
        try {
            DB::transaction($change);
        } catch (QueryException $e) {
            if (str_contains($e->getMessage(), 'An organisation must keep at least one owner')) {
                throw ValidationException::withMessages(['member' => 'An organisation must keep at least one owner. Make someone else an owner first.']);
            }
            throw $e;
        }
    }
}
