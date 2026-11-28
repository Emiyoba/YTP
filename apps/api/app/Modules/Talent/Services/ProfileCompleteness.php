<?php

namespace App\Modules\Talent\Services;

use App\Models\User;
use App\Modules\Talent\Models\TalentEducation;
use App\Modules\Talent\Models\TalentProfile;

/**
 * Profile completion checklist (M2_PLAN §3, D-046, D-050). Equally weighted
 * items for the currently available sections, normal rounding (half up,
 * 7/8 = 88%). It describes how much of the profile is filled in; it is never
 * a rating of the person or their employability, never stored and never
 * shown to employers or IAZ. Certifications are optional and not counted.
 */
class ProfileCompleteness
{
    public const NOTE = 'This shows how much of the currently available sections of your profile is filled in. It is not a rating of you or your employability. The percentage may change as new sections become available.';

    /**
     * @return array{percent: int, completed: int, total: int, items: list<array{key: string, label: string, done: bool, section: string, href: string}>, note: string}
     */
    public function for(?TalentProfile $profile, ?User $user = null): array
    {
        $profile?->loadMissing(['industries', 'careerInterests']);
        $userId = $user?->id ?? $profile?->user_id;
        $personal = '/app/talent/profile/personal';

        $items = [
            ['key' => 'category', 'label' => 'Choose your career stage', 'done' => $profile !== null, 'section' => 'personal', 'href' => $personal],
            ['key' => 'headline', 'label' => 'Add a short headline', 'done' => filled($profile?->headline), 'section' => 'personal', 'href' => $personal],
            ['key' => 'bio', 'label' => 'Write a biography of at least 50 characters', 'done' => mb_strlen((string) $profile?->bio) >= 50, 'section' => 'personal', 'href' => $personal],
            ['key' => 'location', 'label' => 'Add your location (province or town)', 'done' => $profile !== null && ($profile->province_id !== null || filled($profile->town)), 'section' => 'personal', 'href' => $personal],
            ['key' => 'availability', 'label' => 'Tell us when you are available', 'done' => $profile !== null, 'section' => 'personal', 'href' => $personal],
            ['key' => 'career_interests', 'label' => 'Add at least one career interest', 'done' => ($profile?->careerInterests->count() ?? 0) > 0, 'section' => 'personal', 'href' => $personal],
            ['key' => 'industries', 'label' => 'Choose at least one preferred industry', 'done' => ($profile?->industries->count() ?? 0) > 0, 'section' => 'personal', 'href' => $personal],
            ['key' => 'education', 'label' => 'Add at least one education record', 'done' => $userId !== null && TalentEducation::where('user_id', $userId)->exists(), 'section' => 'education', 'href' => '/app/talent/profile/education'],
        ];

        $completed = count(array_filter($items, fn ($i) => $i['done']));

        return [
            'percent' => (int) round($completed * 100 / count($items), 0, PHP_ROUND_HALF_UP),
            'completed' => $completed,
            'total' => count($items),
            'items' => $items,
            'note' => self::NOTE,
        ];
    }
}
