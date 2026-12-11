<?php

namespace App\Modules\Mentorship\Services;

use App\Models\User;
use App\Modules\Mentorship\Models\MentorAffiliation;
use App\Modules\Mentorship\Models\MentorProfile;
use App\Modules\Mentorship\Models\MentorshipBlock;
use App\Modules\Mentorship\Models\OrganisationMentorshipProfile;
use App\Modules\Opportunities\Models\Organisation;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Mentorship discovery (M7.4 §4.2, K6, D-156): signed-in, verified accounts that made the adult
 * declaration find mentors and organisations with plain filters (no AI matching, H21). Shown mentors:
 * published, opted in, holding the Mentor role, active, never the viewer and never someone either of
 * them has blocked. Shown organisations: a visible mentorship profile (J2, J3). Newest published first.
 */
class Discovery
{
    public const PER_PAGE = 20;

    public function __construct(
        private readonly ProfilePresenter $present,
        private readonly MentorshipRequests $requests,
    ) {}

    public function requireDeclaration(User $viewer): void
    {
        if ($viewer->mentorship_adult_declared_at === null) {
            throw ValidationException::withMessages(['adult_declaration' => 'Confirm that you are 18 or over to find a mentor.']);
        }
    }

    /** @return Builder<MentorProfile> */
    public function mentors(User $viewer): Builder
    {
        $mentorIds = DB::table('role_user')->join('permission_role', 'permission_role.role_id', '=', 'role_user.role_id')
            ->join('permissions', 'permissions.id', '=', 'permission_role.permission_id')
            ->where('permissions.slug', 'mentorship.mentor')->select('role_user.user_id');

        return MentorProfile::query()
            ->where('status', MentorProfile::PUBLISHED)->where('discoverable', true)
            ->whereIn('user_id', $mentorIds)
            ->whereIn('user_id', User::where('status', User::STATUS_ACTIVE)->select('id'))
            ->where('user_id', '<>', $viewer->id)
            ->whereNotIn('user_id', MentorshipBlock::hiddenFrom($viewer->id));
    }

    /** @param array<string, mixed> $filters */
    public function searchMentors(User $viewer, array $filters): LengthAwarePaginator
    {
        $this->requireDeclaration($viewer);
        $query = $this->mentors($viewer);
        foreach (['topic' => 'topics', 'language' => 'languages', 'industry' => 'industries', 'skill' => 'skills'] as $filter => $relation) {
            if (! empty($filters[$filter])) {
                $query->whereHas($relation, fn ($q) => $q->whereKey($filters[$filter]));
            }
        }
        if (! empty($filters['experience'])) {
            $query->where('experience_band', $filters['experience']);
        }
        if (! empty($filters['organisation'])) {
            $query->whereIn('user_id', MentorAffiliation::where('organisation_id', $filters['organisation'])
                ->where('status', MentorAffiliation::ACTIVE)->where('show_on_profile', true)->select('user_id'));
        }
        if (! empty($filters['accepting'])) {
            $query->where('accepting_mentees', true);
        }
        if (! empty($filters['q'])) {
            $like = '%'.addcslashes(mb_strtolower((string) $filters['q']), '%_\\').'%';
            $query->where(fn ($q) => $q->whereRaw('lower(headline) like ?', [$like])->orWhereRaw('lower(bio) like ?', [$like])
                ->orWhereIn('user_id', User::whereRaw("lower(first_name || ' ' || last_name) like ?", [$like])->select('id')));
        }

        return $query->orderByDesc('published_at')->orderBy('id')->paginate(self::PER_PAGE);
    }

    public function mentor(User $viewer, string $profileId): MentorProfile
    {
        $this->requireDeclaration($viewer);
        $profile = $this->mentors($viewer)->whereKey($profileId)->first();
        abort_if($profile === null, 404);

        return $profile;
    }

    /** A mentor card: the M7.1 §7 fields and whether requests are possible now. @return array<string, mixed> */
    public function card(MentorProfile $profile): array
    {
        return $this->present->discovery($profile) + ['availability' => $this->requests->availability($profile)];
    }

    /** @return Builder<Organisation> */
    public function organisations(): Builder
    {
        return Organisation::query()->whereIn('mentorship_mode', ['offers', 'supports'])
            ->where('verification_status', Organisation::VERIFIED)->where('verification_expires_at', '>', now())->whereNull('suspended_at')
            ->whereIn('id', OrganisationMentorshipProfile::where('status', OrganisationMentorshipProfile::PUBLISHED)->select('organisation_id'));
    }

    /** @param array<string, mixed> $filters */
    public function searchOrganisations(User $viewer, array $filters): LengthAwarePaginator
    {
        $this->requireDeclaration($viewer);
        $query = $this->organisations();
        if (! empty($filters['mode'])) {
            $query->where('mentorship_mode', $filters['mode']);
        }
        foreach (['topic' => 'topics', 'language' => 'languages'] as $filter => $relation) {
            if (! empty($filters[$filter])) {
                $query->whereIn('id', OrganisationMentorshipProfile::whereHas($relation, fn ($q) => $q->whereKey($filters[$filter]))->select('organisation_id'));
            }
        }
        if (! empty($filters['q'])) {
            $query->whereRaw('lower(name) like ?', ['%'.addcslashes(mb_strtolower((string) $filters['q']), '%_\\').'%']);
        }

        return $query->orderBy('name')->orderBy('id')->paginate(self::PER_PAGE);
    }

    /** @return array{0: Organisation, 1: OrganisationMentorshipProfile} */
    public function organisation(User $viewer, string $organisationId): array
    {
        $this->requireDeclaration($viewer);
        $organisation = $this->organisations()->whereKey($organisationId)->first();
        abort_if($organisation === null, 404);

        return [$organisation, OrganisationMentorshipProfile::where('organisation_id', $organisation->id)->firstOrFail()];
    }
}
