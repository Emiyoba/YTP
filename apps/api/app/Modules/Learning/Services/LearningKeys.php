<?php

namespace App\Modules\Learning\Services;

use App\Models\User;
use App\Modules\Audit\AuditLogger;
use App\Modules\Mentorship\Models\OrganisationMemberPermission as Key;
use App\Modules\Opportunities\Models\Organisation;
use App\Modules\Opportunities\Models\OrganisationMember;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * An organisation's learning keys (M8.2, M8_1_DESIGN §4, D-214), kept per member in the same table as the
 * M7.3 mentorship keys. None is implied by membership or by being an owner.
 *  - learning.manager: owners give and take it, and an owner may take it themselves;
 *  - learning.instructor and learning.reporting: holders of learning.manager give and take them, never to
 *    themselves.
 */
class LearningKeys
{
    public const MANAGER = 'learning.manager';

    public const INSTRUCTOR = 'learning.instructor';

    public const REPORTING = 'learning.reporting';

    public const KEYS = [self::MANAGER, self::INSTRUCTOR, self::REPORTING];

    public function __construct(private readonly AuditLogger $audit) {}

    /** The caller's membership, or 404 for anyone who is not a member. */
    public function member(User $user, string $organisationId): OrganisationMember
    {
        $member = OrganisationMember::with('organisation')->where('organisation_id', $organisationId)->where('user_id', $user->id)->first();
        abort_if($member === null, 404);

        return $member;
    }

    /** @return list<string> */
    public function keysOf(OrganisationMember $member): array
    {
        return Key::where('organisation_member_id', $member->id)->whereIn('permission', self::KEYS)->orderBy('permission')->pluck('permission')->all();
    }

    public function has(OrganisationMember $member, string $key): bool
    {
        return Key::where('organisation_member_id', $member->id)->where('permission', $key)->exists();
    }

    /** Owners and learning managers act for the organisation's provider record. */
    public function canManage(OrganisationMember $member): bool
    {
        return $member->isOwner() || $this->has($member, self::MANAGER);
    }

    public static function label(string $key): string
    {
        return [self::MANAGER => 'Learning manager', self::INSTRUCTOR => 'Instructor', self::REPORTING => 'Learning reports'][$key] ?? $key;
    }

    /**
     * Who hears about the organisation's provider request: its owners and learning managers.
     *
     * @return Collection<int, User>
     */
    public function contacts(string $organisationId): Collection
    {
        return OrganisationMember::with('user')->where('organisation_id', $organisationId)
            ->where(fn ($q) => $q->where('role', OrganisationMember::OWNER)
                ->orWhereIn('id', Key::where('permission', self::MANAGER)->select('organisation_member_id')))
            ->get()->pluck('user')->filter()->unique('id')->values();
    }

    /**
     * Replace one member's learning keys (their mentorship keys are untouched).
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
            $wanted = array_values(array_intersect(self::KEYS, array_unique($keys)));
            $added = array_values(array_diff($wanted, $current));
            $removed = array_values(array_diff($current, $wanted));
            $changed = [...$added, ...$removed];
            if ($changed === []) {
                return $current;
            }

            if (in_array(self::MANAGER, $changed, true)) {
                abort_unless($actor->isOwner(), 403, 'Only an owner of this organisation can give or remove the Learning manager permission.');
            }
            if (array_diff($changed, [self::MANAGER]) !== []) {
                abort_unless($this->has($actor, self::MANAGER), 403, 'You need the "Learning manager" permission in this organisation.');
                abort_if($target->id === $actor->id, 403, 'Another learning manager must change your own Instructor and Learning reports permissions.');
            }

            Key::where('organisation_member_id', $target->id)->whereIn('permission', $removed)->delete();
            if (in_array(self::INSTRUCTOR, $removed, true)) {
                CourseInstructors::removeForMember($target->id, $actor->user); // M8.3, C10
            }
            foreach ($added as $key) {
                Key::create(['organisation_member_id' => $target->id, 'permission' => $key, 'granted_by' => $actor->user_id, 'granted_at' => now()]);
            }
            $this->audit->record('learning.key.changed', $actor->user, $target->organisation, ['keys' => $current], ['keys' => $wanted], [
                'organisation_id' => $actor->organisation_id, 'member_id' => $target->id, 'added' => $added, 'removed' => $removed,
            ]);

            return $this->keysOf($target);
        });
    }
}
