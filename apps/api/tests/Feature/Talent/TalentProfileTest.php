<?php

namespace Tests\Feature\Talent;

use App\Modules\Audit\Models\AuditLog;
use App\Modules\Talent\Models\Industry;
use App\Modules\Talent\Models\Province;
use App\Modules\Talent\Models\TalentProfile;
use PHPUnit\Framework\Attributes\DataProvider;

class TalentProfileTest extends TalentTestCase
{
    public function test_viewing_never_creates_a_profile(): void
    {
        $user = $this->youth();

        $this->actingAs($user)->getJson('/api/v1/me/talent-profile')->assertOk()
            ->assertJsonPath('profile', null)
            ->assertJsonPath('completeness.percent', 0)
            ->assertJsonPath('completeness.completed', 0);

        $this->assertSame(0, TalentProfile::count());
    }

    public function test_first_save_creates_a_private_profile_and_later_saves_update_it(): void
    {
        $user = $this->youth();

        $this->saveProfile($user)->assertCreated()
            ->assertJsonPath('profile.visibility', 'private')
            ->assertJsonPath('profile.career_interests', ['Data analyst', 'Monitoring and evaluation'])
            ->assertJsonPath('profile.province.name', 'Lusaka')
            ->assertJsonPath('completeness.percent', 88); // 7 of 8: education not added yet (D-050)

        $this->saveProfile($user, ['headline' => 'Data analyst', 'career_interests' => ['Data analyst']])->assertOk()
            ->assertJsonPath('profile.headline', 'Data analyst');

        $this->assertSame(1, TalentProfile::count());
        $this->assertSame('private', TalentProfile::sole()->visibility);
    }

    public function test_an_incomplete_profile_can_be_saved_and_finished_later(): void
    {
        $this->saveProfile($this->youth(), [
            'headline' => null, 'bio' => null, 'province_id' => null, 'town' => null,
            'open_to' => [], 'industries' => [], 'career_interests' => [],
        ])->assertCreated()
            ->assertJsonPath('completeness.completed', 2) // career stage + availability
            ->assertJsonPath('completeness.percent', 25); // 2 of 8
    }

    public function test_completing_a_profile_never_requires_or_causes_discoverability(): void
    {
        $this->saveProfile($this->youth())->assertCreated()->assertJsonPath('completeness.percent', 88)
            ->assertJsonPath('profile.visibility', 'private');
    }

    public function test_visibility_and_user_id_in_a_profile_save_are_ignored(): void
    {
        $user = $this->youth();
        $other = $this->youth();

        $this->saveProfile($user, ['visibility' => 'discoverable', 'user_id' => $other->id])->assertCreated();

        $profile = TalentProfile::sole();
        $this->assertSame($user->id, $profile->user_id);
        $this->assertSame('private', $profile->visibility);
        $this->assertNull($other->fresh()->talentProfile);
    }

    public function test_each_user_only_ever_sees_and_changes_their_own_profile(): void
    {
        $a = $this->youth();
        $b = $this->youth();
        $this->saveProfile($a, ['headline' => 'A headline'])->assertCreated();

        $this->actingAsFresh($b)->getJson('/api/v1/me/talent-profile')->assertJsonPath('profile', null);
        $this->saveProfile($b, ['headline' => 'B headline'])->assertCreated();

        $this->assertSame('A headline', $a->fresh()->talentProfile->headline);
        $this->assertSame(2, TalentProfile::count());
    }

    /** @return array<string, array{array<string, mixed>, string}> */
    public static function invalidInput(): array
    {
        return [
            'missing category' => [['category' => null], 'category'],
            'unknown category' => [['category' => 'manager'], 'category'],
            'missing availability' => [['availability' => null], 'availability'],
            'unknown availability' => [['availability' => 'someday'], 'availability'],
            'long headline' => [['headline' => str_repeat('a', 121)], 'headline'],
            'long bio' => [['bio' => str_repeat('a', 2001)], 'bio'],
            'long town' => [['town' => str_repeat('a', 101)], 'town'],
            'long note' => [['availability_note' => str_repeat('a', 201)], 'availability_note'],
            'unknown open_to' => [['open_to' => ['jobs', 'gigs']], 'open_to.1'],
            'bad province' => [['province_id' => 'not-a-uuid'], 'province_id'],
            'too many industries' => [['industries' => 'six'], 'industries'],
            'too many interests' => [['career_interests' => array_map(fn ($i) => "Role {$i}", range(1, 11))], 'career_interests'],
            'short interest' => [['career_interests' => ['A']], 'career_interests.0'],
            'duplicate interest (case)' => [['career_interests' => ['Nurse', 'nurse']], 'career_interests.1'],
        ];
    }

    #[DataProvider('invalidInput')]
    public function test_profile_input_is_validated(array $overrides, string $field): void
    {
        if (($overrides['industries'] ?? null) === 'six') {
            $overrides['industries'] = Industry::limit(6)->pluck('id')->all();
        }

        $this->saveProfile($this->youth(), $overrides)->assertUnprocessable()->assertJsonValidationErrors($field);
        $this->assertSame(0, TalentProfile::count());
    }

    public function test_inactive_reference_entries_cannot_be_chosen_but_existing_choices_still_save(): void
    {
        $user = $this->youth();
        $this->saveProfile($user)->assertCreated();

        Industry::where('slug', 'health')->update(['status' => 'retired']);
        Province::where('slug', 'lusaka')->update(['status' => 'inactive']);

        // Keeping the already-saved (now inactive) values is allowed...
        $this->saveProfile($user, ['headline' => 'Updated'])->assertOk()
            ->assertJsonPath('profile.province.active', false);

        // ...but they cannot be newly selected by someone else.
        $this->actingAsFresh($this->youth());
        $this->saveProfile(auth()->user())->assertJsonValidationErrors(['province_id', 'industries.0']);
    }

    public function test_text_is_stored_as_plain_text_without_control_characters(): void
    {
        $this->saveProfile($this->youth(), [
            'bio' => "  Line one\r\nLine two\x07 <script>alert(1)</script>  ",
        ])->assertCreated()
            ->assertJsonPath('profile.bio', "Line one\nLine two <script>alert(1)</script>");
        // Stored verbatim as text; the web app escapes it when rendering.
    }

    public function test_audit_records_which_fields_changed_but_never_their_content(): void
    {
        $user = $this->youth();
        $this->saveProfile($user)->assertCreated();
        $this->saveProfile($user, ['bio' => 'A completely different biography that is long enough to count.'])->assertOk();

        $created = AuditLog::where('action', 'talent.profile_created')->sole();
        $updated = AuditLog::where('action', 'talent.profile_updated')->sole();
        $this->assertSame(['bio'], $updated->metadata['fields']);

        foreach ([$created, $updated] as $log) {
            $json = json_encode($log->toArray());
            $this->assertStringNotContainsString('biography', $json);
            $this->assertStringNotContainsString('Data analyst', $json);
            $this->assertNull($log->before);
            $this->assertNull($log->after);
        }

        // Saving the same data again records nothing.
        $this->saveProfile($user, ['bio' => 'A completely different biography that is long enough to count.']);
        $this->assertSame(1, AuditLog::where('action', 'talent.profile_updated')->count());
    }

    public function test_completeness_lists_missing_items_and_never_presents_a_rating(): void
    {
        $user = $this->youth();
        $this->saveProfile($user, ['headline' => null, 'industries' => []])->assertCreated();

        $c = $this->getJson('/api/v1/me/talent/completeness')->assertOk()->json();

        $this->assertSame(5, $c['completed']);
        $this->assertSame(8, $c['total']);
        $this->assertSame(63, $c['percent']); // 5 of 8 = 62.5, rounded half up (D-050)
        $missing = collect($c['items'])->where('done', false)->pluck('key')->all();
        $this->assertSame(['headline', 'industries', 'education'], $missing);
        $this->assertSame('/app/talent/profile/personal', $c['items'][1]['href']);
        $this->assertStringContainsString('currently available sections', $c['note']);
        $this->assertStringContainsString('not a rating of you or your employability', $c['note']);
        $this->assertStringContainsString('may change as new sections become available', $c['note']);
        $this->assertArrayNotHasKey('score', $c);
    }

    public function test_profile_saves_are_rate_limited(): void
    {
        $user = $this->youth();
        for ($i = 0; $i < 30; $i++) {
            $this->saveProfile($user)->assertSuccessful();
        }
        $this->saveProfile($user)->assertTooManyRequests();
    }
}
