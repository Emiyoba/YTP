<?php

namespace App\Modules\Talent\Services;

use App\Modules\Talent\Models\TalentProfile;

/**
 * Profile completion checklist (M2_PLAN §3, D-046). Counts only sections that
 * are currently available. It describes how much of the profile is filled in;
 * it is never a rating of the person or their employability, never stored and
 * never shown to employers or IAZ.
 */
class ProfileCompleteness
{
    public const NOTE = 'This shows how much of the currently available sections of your profile is filled in. It is not a rating of you or your employability. It can change when new sections open.';

    /**
     * @return array{percent: int, completed: int, total: int, items: list<array{key: string, label: string, done: bool, section: string, href: string}>, note: string}
     */
    public function for(?TalentProfile $profile): array
    {
        $profile?->loadMissing(['industries', 'careerInterests']);
        $personal = '/app/talent/profile/personal';

        $items = [
            ['key' => 'category', 'label' => 'Choose your career stage', 'done' => $profile !== null],
            ['key' => 'headline', 'label' => 'Add a short headline', 'done' => filled($profile?->headline)],
            ['key' => 'bio', 'label' => 'Write a biography of at least 50 characters', 'done' => mb_strlen((string) $profile?->bio) >= 50],
            ['key' => 'location', 'label' => 'Add your location (province or town)', 'done' => $profile !== null && ($profile->province_id !== null || filled($profile->town))],
            ['key' => 'availability', 'label' => 'Tell us when you are available', 'done' => $profile !== null],
            ['key' => 'career_interests', 'label' => 'Add at least one career interest', 'done' => ($profile?->careerInterests->count() ?? 0) > 0],
            ['key' => 'industries', 'label' => 'Choose at least one preferred industry', 'done' => ($profile?->industries->count() ?? 0) > 0],
        ];

        $items = array_map(fn (array $i) => $i + ['section' => 'personal', 'href' => $personal], $items);
        $completed = count(array_filter($items, fn ($i) => $i['done']));

        return [
            'percent' => (int) floor($completed * 100 / count($items)),
            'completed' => $completed,
            'total' => count($items),
            'items' => $items,
            'note' => self::NOTE,
        ];
    }
}
