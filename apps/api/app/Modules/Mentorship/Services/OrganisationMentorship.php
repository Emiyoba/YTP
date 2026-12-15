<?php

namespace App\Modules\Mentorship\Services;

use App\Models\User;
use App\Modules\Audit\AuditLogger;
use App\Modules\Mentorship\Models\MentorAffiliation;
use App\Modules\Mentorship\Models\MentorTopic;
use App\Modules\Mentorship\Models\OrganisationMemberPermission as Key;
use App\Modules\Mentorship\Models\OrganisationMentorshipProfile as Profile;
use App\Modules\Opportunities\Models\Organisation;
use App\Modules\Opportunities\Models\OrganisationMember;
use App\Modules\Talent\Models\Language;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * An organisation's part in mentorship (M7.3 §4, D-151): its mode, the members' mentorship keys and its
 * mentorship profile. Members still need the Employer role (H4); keys are never implied by membership.
 */
class OrganisationMentorship
{
    public const MODES = ['none', 'offers', 'supports'];

    public function __construct(private readonly AuditLogger $audit) {}

    /** The caller's membership, or 404 for anyone who is not a member. */
    public function member(User $user, string $organisationId): OrganisationMember
    {
        $member = OrganisationMember::with('organisation')->where('organisation_id', $organisationId)->where('user_id', $user->id)->first();
        abort_if($member === null, 404);

        return $member;
    }

    /**
     * The member's mentorship keys only: M8.2 learning keys share the table, and setKeys replaces the whole list.
     *
     * @return list<string>
     */
    public function keysOf(OrganisationMember $member): array
    {
        return Key::where('organisation_member_id', $member->id)->whereIn('permission', Key::KEYS)->orderBy('permission')->pluck('permission')->all();
    }

    public function has(OrganisationMember $member, string $key): bool
    {
        return Key::where('organisation_member_id', $member->id)->where('permission', $key)->exists();
    }

    public function require(OrganisationMember $member, string $key): void
    {
        abort_unless($this->has($member, $key), 403, 'You need the "'.self::label($key).'" mentorship permission in this organisation.');
    }

    public static function label(string $key): string
    {
        return [
            Key::ADMIN => 'Mentorship administrator', Key::COORDINATOR => 'Mentor coordinator',
            Key::PROGRAMME_MANAGER => 'Programme manager', Key::CONTENT_MANAGER => 'Content manager', Key::REPORTING => 'Reporting',
        ][$key] ?? $key;
    }

    /**
     * Who handles the organisation's mentors and requests: members holding the coordinator key, or its
     * owners when no one does (so notices never go nowhere).
     *
     * @return Collection<int, User>
     */
    public function coordinators(string $organisationId): Collection
    {
        $members = OrganisationMember::with('user')->where('organisation_id', $organisationId)
            ->whereIn('id', Key::where('permission', Key::COORDINATOR)->select('organisation_member_id'))->get();
        if ($members->isEmpty()) {
            $members = OrganisationMember::with('user')->where('organisation_id', $organisationId)->where('role', OrganisationMember::OWNER)->get();
        }

        return $members->pluck('user')->filter()->values();
    }

    /** Verified, not suspended, mentorship turned on and the profile published (J2, J3). */
    public function visible(Organisation $organisation, ?Profile $profile): bool
    {
        return $organisation->mentorship_mode !== 'none' && $organisation->isVerified() && ! $organisation->isSuspended()
            && $profile?->status === Profile::PUBLISHED;
    }

    /** May this organisation publish its profile or invite mentors now? Null when it may, else why not. */
    public function blockedReason(Organisation $organisation): ?string
    {
        if ($organisation->isSuspended()) {
            return 'This organisation is suspended by YTP.';
        }
        if (! $organisation->isVerified()) {
            return 'Only organisations verified by YTP can take part in mentorship. You can prepare your profile now.';
        }

        return null;
    }

    public function setMode(OrganisationMember $actor, string $mode): Organisation
    {
        $this->require($actor, Key::ADMIN);

        return DB::transaction(function () use ($actor, $mode) {
            $organisation = Organisation::whereKey($actor->organisation_id)->lockForUpdate()->firstOrFail();
            $before = $organisation->mentorship_mode;
            if ($before === $mode) {
                return $organisation;
            }
            if ($before === 'offers' && MentorAffiliation::where('organisation_id', $organisation->id)->held()->exists()) {
                throw ValidationException::withMessages(['mode' => 'End or withdraw your mentor affiliations and invitations before you stop offering mentorship.']);
            }
            $organisation->forceFill(['mentorship_mode' => $mode])->save();
            $this->audit->record('mentorship.organisation.mode_changed', $actor->user, $organisation, ['mentorship_mode' => $before], ['mentorship_mode' => $mode], ['organisation_id' => $organisation->id]);

            return $organisation;
        });
    }

    /**
     * Replace one member's keys. Owners give and take `mentorship.admin` (including to themselves) and may
     * set their own keys; administrators give and take the other keys, but not their own.
     *
     * @param  list<string>  $keys
     * @return list<string>
     */
    public function setKeys(OrganisationMember $actor, string $memberId, array $keys): array
    {
        return DB::transaction(function () use ($actor, $memberId, $keys) {
            Organisation::whereKey($actor->organisation_id)->lockForUpdate()->firstOrFail();
            $target = OrganisationMember::whereKey($memberId)->where('organisation_id', $actor->organisation_id)->first();
            abort_if($target === null, 404);

            $current = $this->keysOf($target);
            $wanted = array_values(array_unique($keys));
            $added = array_values(array_diff($wanted, $current));
            $removed = array_values(array_diff($current, $wanted));
            $changed = [...$added, ...$removed];
            if ($changed === []) {
                return $current;
            }

            $isOwner = $actor->isOwner();
            $isAdmin = $this->has($actor, Key::ADMIN);
            if (in_array(Key::ADMIN, $changed, true) && ! $isOwner) {
                abort(403, 'Only an owner of this organisation can give or remove the Mentorship administrator permission.');
            }
            if (array_diff($changed, [Key::ADMIN]) !== []) {
                abort_unless($isAdmin || ($isOwner && $target->id === $actor->id && in_array(Key::ADMIN, $wanted, true)), 403, 'You need the "Mentorship administrator" permission in this organisation.');
                abort_if($target->id === $actor->id && ! $isOwner, 403, 'Another mentorship administrator or an owner must change your own permissions.');
            }

            Key::where('organisation_member_id', $target->id)->whereIn('permission', $removed)->delete();
            foreach ($added as $key) {
                Key::create(['organisation_member_id' => $target->id, 'permission' => $key, 'granted_by' => $actor->user_id, 'granted_at' => now()]);
            }
            $this->audit->record('mentorship.organisation.permissions_changed', $actor->user, $target->organisation, ['keys' => $current], ['keys' => $wanted], [
                'organisation_id' => $actor->organisation_id, 'member_id' => $target->id, 'added' => $added, 'removed' => $removed,
            ]);

            return $this->keysOf($target);
        });
    }

    /** @param array<string, mixed> $data validated input */
    public function saveProfile(OrganisationMember $actor, array $data): Profile
    {
        $this->require($actor, Key::ADMIN);

        return DB::transaction(function () use ($actor, $data) {
            Organisation::whereKey($actor->organisation_id)->lockForUpdate()->firstOrFail();
            $profile = Profile::firstOrNew(['organisation_id' => $actor->organisation_id]);
            if ($profile->status === Profile::HIDDEN) {
                throw ValidationException::withMessages(['profile' => 'This mentorship profile is hidden by YTP moderation and cannot be changed until the review ends.']);
            }
            $fields = array_intersect_key($data, array_flip(['summary', 'how_we_mentor']));
            $profile->fill($fields)->save();
            $lists = [];
            foreach (['topics' => [MentorTopic::class, Profile::MAX_TOPICS], 'languages' => [Language::class, Profile::MAX_LANGUAGES]] as $key => [$model, $max]) {
                if (array_key_exists($key, $data)) {
                    $ids = array_values(array_unique($data[$key]));
                    if (count($ids) > $max) {
                        throw ValidationException::withMessages([$key => "Choose at most {$max}."]);
                    }
                    $current = $profile->{$key}()->pluck($profile->{$key}()->getRelated()->getTable().'.id')->all();
                    $ok = $model::query()->whereKey($ids)->get(['id', 'status'])->filter(fn ($r) => $r->status === 'active' || in_array($r->id, $current, true))->count();
                    if ($ok !== count($ids)) {
                        throw ValidationException::withMessages([$key => 'One of the entries chosen is not available. Reload the page and choose again.']);
                    }
                    $profile->{$key}()->sync($ids);
                    $lists[$key] = count($ids);
                }
            }
            if ($profile->status === Profile::PUBLISHED && $this->missing($profile) !== []) {
                throw ValidationException::withMessages(['profile' => 'A published profile must keep a summary, at least one topic and one language. Unpublish it first.']);
            }
            $this->audit->record('mentorship.organisation.profile_saved', $actor->user, $profile, null, $fields ?: null, ['organisation_id' => $actor->organisation_id] + ($lists ? ['lists' => $lists] : []));

            return $profile->fresh();
        });
    }

    public function publish(OrganisationMember $actor): Profile
    {
        $this->require($actor, Key::ADMIN);

        return DB::transaction(function () use ($actor) {
            $organisation = Organisation::whereKey($actor->organisation_id)->lockForUpdate()->firstOrFail();
            $profile = Profile::where('organisation_id', $organisation->id)->first();
            if ($profile === null) {
                throw ValidationException::withMessages(['profile' => 'Write your mentorship profile first.']);
            }
            if ($profile->status !== Profile::DRAFT) {
                throw ValidationException::withMessages(['profile' => $profile->status === Profile::PUBLISHED ? 'The profile is already published.' : 'This mentorship profile is hidden by YTP moderation.']);
            }
            if ($organisation->mentorship_mode === 'none') {
                throw ValidationException::withMessages(['profile' => 'Choose whether the organisation offers or supports mentorship first.']);
            }
            if ($reason = $this->blockedReason($organisation)) {
                throw ValidationException::withMessages(['profile' => $reason]);
            }
            if ($missing = $this->missing($profile)) {
                throw ValidationException::withMessages(['profile' => 'Before publishing, add: '.implode(', ', $missing).'.']);
            }
            $profile->forceFill(['status' => Profile::PUBLISHED, 'published_at' => $profile->published_at ?? now()])->save();
            $this->audit->record('mentorship.organisation.profile_published', $actor->user, $profile, ['status' => Profile::DRAFT], ['status' => Profile::PUBLISHED], ['organisation_id' => $organisation->id]);

            return $profile;
        });
    }

    public function unpublish(OrganisationMember $actor): Profile
    {
        $this->require($actor, Key::ADMIN);
        $profile = Profile::where('organisation_id', $actor->organisation_id)->where('status', Profile::PUBLISHED)->first();
        if ($profile === null) {
            throw ValidationException::withMessages(['profile' => 'The profile is not published.']);
        }
        $profile->forceFill(['status' => Profile::DRAFT])->save();
        $this->audit->record('mentorship.organisation.profile_unpublished', $actor->user, $profile, ['status' => Profile::PUBLISHED], ['status' => Profile::DRAFT], ['organisation_id' => $actor->organisation_id]);

        return $profile;
    }

    /** @return list<string> */
    public function missing(?Profile $profile): array
    {
        $missing = [];
        if (blank($profile?->summary)) {
            $missing[] = 'a summary';
        }
        if ($profile === null || ! $profile->topics()->exists()) {
            $missing[] = 'at least one mentoring topic';
        }
        if ($profile === null || ! $profile->languages()->exists()) {
            $missing[] = 'at least one language';
        }

        return $missing;
    }
}
