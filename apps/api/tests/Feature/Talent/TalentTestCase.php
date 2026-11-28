<?php

namespace Tests\Feature\Talent;

use App\Models\User;
use App\Modules\Talent\Models\Industry;
use App\Modules\Talent\Models\Province;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Identity\IdentityTestCase;

abstract class TalentTestCase extends IdentityTestCase
{
    protected function youth(): User
    {
        return $this->user('youth');
    }

    /** @param  array<string, mixed>  $overrides */
    protected function profileData(array $overrides = []): array
    {
        return array_merge([
            'category' => 'graduate',
            'headline' => 'Junior data analyst',
            'bio' => 'Recent statistics graduate interested in public health data and community programmes.',
            'province_id' => Province::where('slug', 'lusaka')->value('id'),
            'town' => 'Lusaka',
            'availability' => 'immediately',
            'availability_note' => null,
            'open_to' => ['jobs', 'internships'],
            'industries' => [Industry::where('slug', 'health')->value('id'), Industry::where('slug', 'ict')->value('id')],
            'career_interests' => ['Data analyst', 'Monitoring and evaluation'],
        ], $overrides);
    }

    protected function saveProfile(User $user, array $overrides = []): TestResponse
    {
        return $this->actingAs($user)->putJson('/api/v1/me/talent-profile', $this->profileData($overrides));
    }

    protected function grantConsent(): TestResponse
    {
        return $this->putJson('/api/v1/me/privacy', [
            'visibility' => 'discoverable',
            'consent' => ['policy_version' => config('privacy.policies.employer_discovery.version'), 'agreed' => true],
        ]);
    }
}
