<?php

namespace App\Modules\Mentorship\Services;

use App\Models\User;
use App\Modules\Mentorship\Models\OrganisationMemberPermission as Key;
use App\Modules\Mentorship\Support\ContentOwner;
use App\Modules\Opportunities\Models\OrganisationMember;

/**
 * Who keeps an organisation's mentorship library and modules (M7.6b, M7_6_PLAN §4.3, D-170): members holding the
 * `mentorship.content_manager` key in an organisation that offers mentorship. They never see mentee progress,
 * answers or shares to individual mentees.
 */
class OrganisationLibrary
{
    public function __construct(private readonly OrganisationMentorship $organisations) {}

    /** The organisation as content owner for this member: 404 for non-members, 403 without the key, without the "offers" mode or when suspended. */
    public function owner(User $user, string $organisationId): ContentOwner
    {
        $member = $this->organisations->member($user, $organisationId);
        $this->organisations->require($member, Key::CONTENT_MANAGER);
        abort_unless($member->organisation->mentorship_mode === 'offers', 403, 'Only an organisation that offers mentorship keeps a mentorship library.');
        abort_if($member->organisation->isSuspended(), 403, 'This organisation is suspended by YTP.');

        return ContentOwner::organisation($member->organisation, $user);
    }

    public function isContentManager(User $user, string $organisationId): bool
    {
        return Key::where('permission', Key::CONTENT_MANAGER)
            ->whereIn('organisation_member_id', OrganisationMember::where('organisation_id', $organisationId)->where('user_id', $user->id)->select('id'))
            ->exists();
    }
}
