<?php

namespace App\Modules\Mentorship\Services;

use App\Models\User;
use App\Modules\Mentorship\Models\MentorAffiliation;
use App\Modules\Mentorship\Models\MentorAvailabilityRule;
use App\Modules\Mentorship\Models\MentorProfile;
use App\Modules\Mentorship\Models\MentorTopic;
use App\Modules\Mentorship\Models\OrganisationMentorshipProfile;
use App\Modules\Opportunities\Models\Organisation;

/**
 * How a mentor profile is shown (M7_1_DESIGN §7). The owner's view has everything they entered; the
 * discovery view (used for the preview now and for discovery in M7.4) never has an email address, a
 * phone number, availability times or any mentee.
 */
class ProfilePresenter
{
    public function __construct(private readonly MentorProfiles $profiles, private readonly OrganisationMentorship $organisations) {}

    /** @return array<string, mixed> */
    public function owner(User $user, ?MentorProfile $profile): array
    {
        $profile?->loadMissing(['skills', 'industries', 'languages', 'topics', 'availability']);

        return [
            'profile' => $profile === null ? null : [
                'id' => $profile->id,
                'status' => $profile->status,
                'paused_reason' => $profile->paused_reason,
                'headline' => $profile->headline,
                'bio' => $profile->bio,
                'experience_band' => $profile->experience_band,
                'max_active_mentees' => $profile->max_active_mentees,
                'accepting_mentees' => $profile->accepting_mentees,
                'discoverable' => $profile->discoverable,
                'published_at' => $profile->published_at?->toIso8601ZuluString(),
                'skills' => $profile->skills->map(fn ($s) => ['id' => $s->id, 'name' => $s->name])->values(),
                'industries' => $profile->industries->map(fn ($i) => ['id' => $i->id, 'name' => $i->name])->values(),
                'languages' => $profile->languages->map(fn ($l) => ['id' => $l->id, 'name' => $l->name])->values(),
                'topics' => $profile->topics->map(fn (MentorTopic $t) => ['id' => $t->id, 'name' => $t->name])->values(),
                'availability' => $profile->availability->map(fn (MentorAvailabilityRule $r) => [
                    'weekday' => $r->weekday, 'starts_at' => substr($r->starts_at, 0, 5), 'ends_at' => substr($r->ends_at, 0, 5),
                ])->values(),
            ],
            'time_zone' => $user->time_zone,
            'adult_declared' => $user->mentorship_adult_declared_at !== null,
            'missing' => $this->profiles->missing($user, $profile),
        ];
    }

    /** @return array<string, mixed> */
    public function discovery(MentorProfile $profile): array
    {
        $profile->loadMissing(['user', 'skills', 'industries', 'languages', 'topics', 'availability']);

        return [
            'id' => $profile->id,
            'display_name' => $profile->user->full_name,
            'headline' => $profile->headline,
            'bio' => $profile->bio,
            'experience_band' => $profile->experience_band,
            'skills' => $profile->skills->pluck('name')->values(),
            'industries' => $profile->industries->pluck('name')->values(),
            'languages' => $profile->languages->pluck('name')->values(),
            'topics' => $profile->topics->pluck('name')->values(),
            'accepting_mentees' => $profile->accepting_mentees,
            'available_days' => $profile->availability->pluck('weekday')->unique()->sort()->values(),
            // M7.3 (J5): organisations the mentor chose to show, while those organisations are visible.
            'organisations' => MentorAffiliation::with('organisation')->where('user_id', $profile->user_id)
                ->where('status', MentorAffiliation::ACTIVE)->where('show_on_profile', true)->get()
                ->filter(fn (MentorAffiliation $a) => $this->organisations->visible($a->organisation, OrganisationMentorshipProfile::where('organisation_id', $a->organisation_id)->first()))
                ->map(fn (MentorAffiliation $a) => $a->organisation->name)->sort()->values(),
        ];
    }

    /**
     * An organisation's mentorship profile as others will see it (M7.3; shown from M7.4). Lists only
     * affiliated mentors whose profiles are published and who chose to show the organisation (J5).
     *
     * @return array<string, mixed>
     */
    public function organisation(Organisation $organisation, OrganisationMentorshipProfile $profile): array
    {
        $profile->loadMissing(['topics', 'languages']);
        $mentors = MentorAffiliation::with('user')->where('organisation_id', $organisation->id)->where('status', MentorAffiliation::ACTIVE)
            ->where('show_on_profile', true)->whereIn('user_id', MentorProfile::where('status', MentorProfile::PUBLISHED)->select('user_id'))->get();

        return [
            'name' => $organisation->name,
            'type' => $organisation->type,
            'mode' => $organisation->mentorship_mode,
            'summary' => $profile->summary,
            'how_we_mentor' => $profile->how_we_mentor,
            'topics' => $profile->topics->pluck('name')->values(),
            'languages' => $profile->languages->pluck('name')->values(),
            'mentors' => $mentors->map(fn (MentorAffiliation $a) => [
                'name' => $a->user->full_name, 'headline' => MentorProfile::where('user_id', $a->user_id)->value('headline'),
            ])->sortBy('name')->values(),
            'visible' => $this->organisations->visible($organisation, $profile),
        ];
    }
}
