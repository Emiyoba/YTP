<?php

namespace Tests\Feature\Mentorship;

use App\Models\User;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Identity\Services\AccountDeletionService;
use App\Modules\Mentorship\Models\MentorProfile;
use App\Modules\Mentorship\Models\MentorTopic;
use App\Modules\Talent\Models\Language;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Identity\IdentityTestCase;

/** M7.2 (M7_1_DESIGN §9, D-146): mentor profiles, the account time zone and the adult declaration. */
class MentorProfileTest extends IdentityTestCase
{
    private User $mentor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->mentor = $this->user('mentor');
    }

    private function language(): Language
    {
        return Language::active()->first() ?? Language::create(['slug' => 'english', 'name' => 'English', 'status' => 'active']);
    }

    /** @return array<string, mixed> */
    private function complete(): array
    {
        return [
            'headline' => 'Software engineer helping graduates into tech',
            'bio' => 'Ten years building software in Lusaka; I mentor graduates on first jobs and interviews.',
            'experience_band' => '5_to_10',
            'max_active_mentees' => 4,
            'discoverable' => true,
            'topics' => [MentorTopic::active()->value('id')],
            'languages' => [$this->language()->id],
            'availability' => [['weekday' => 2, 'starts_at' => '17:00', 'ends_at' => '19:00']],
        ];
    }

    private function declare(User $user): void
    {
        $this->actingAsFresh($user)->postJson('/api/v1/mentorship/adult-declaration', ['confirm' => true])->assertOk();
    }

    public function test_only_the_mentor_role_may_have_a_profile(): void
    {
        foreach (['youth', 'employer', 'client', 'iaz_admin'] as $role) {
            $this->actingAsFresh($this->user($role))->getJson('/api/v1/mentorship/mentor-profile')->assertForbidden();
            $this->actingAsFresh($this->user($role))->putJson('/api/v1/mentorship/mentor-profile', ['headline' => 'Hello there'])->assertForbidden();
        }
        $this->actingAsFresh($this->mentor)->getJson('/api/v1/mentorship/mentor-profile')
            ->assertOk()->assertJsonPath('data.profile', null)->assertJsonPath('data.time_zone', 'Africa/Lusaka')
            ->assertJsonPath('data.adult_declared', false);
    }

    public function test_the_topics_catalogue_is_seeded(): void
    {
        $this->actingAsFresh($this->user('youth'))->getJson('/api/v1/mentorship/topics')->assertOk()->assertJsonCount(8, 'data');
    }

    public function test_a_mentor_creates_and_publishes_a_profile(): void
    {
        $this->declare($this->mentor);
        $this->actingAsFresh($this->mentor)->putJson('/api/v1/mentorship/mentor-profile', $this->complete())
            ->assertOk()->assertJsonPath('data.profile.status', 'draft')->assertJsonPath('data.missing', [])
            ->assertJsonPath('data.profile.availability.0.starts_at', '17:00');
        $this->actingAsFresh($this->mentor)->postJson('/api/v1/mentorship/mentor-profile/publish')
            ->assertOk()->assertJsonPath('data.profile.status', 'published');
        $this->assertNotNull(MentorProfile::where('user_id', $this->mentor->id)->value('published_at'));
        $this->assertSame(1, AuditLog::where('action', 'mentorship.profile.published')->count());
        $this->assertSame(1, AuditLog::where('action', 'mentorship.profile.created')->count());
    }

    public function test_publishing_needs_the_declaration_and_the_required_fields(): void
    {
        $this->actingAsFresh($this->mentor)->putJson('/api/v1/mentorship/mentor-profile', ['max_active_mentees' => 2])->assertOk()
            ->assertJsonPath('data.missing', ['the adult declaration', 'a headline', 'a description of your experience', 'at least one mentoring topic', 'at least one language']);
        $this->actingAsFresh($this->mentor)->postJson('/api/v1/mentorship/mentor-profile/publish')->assertUnprocessable()->assertJsonValidationErrors('profile');

        $this->actingAsFresh($this->mentor)->putJson('/api/v1/mentorship/mentor-profile', $this->complete())->assertOk()
            ->assertJsonPath('data.missing', ['the adult declaration']);
        $this->actingAsFresh($this->mentor)->postJson('/api/v1/mentorship/mentor-profile/publish')->assertUnprocessable();
        $this->assertSame('draft', MentorProfile::where('user_id', $this->mentor->id)->value('status'));
    }

    public function test_publishing_without_a_profile_is_refused(): void
    {
        $this->actingAsFresh($this->mentor)->postJson('/api/v1/mentorship/mentor-profile/publish')->assertUnprocessable()->assertJsonValidationErrors('profile');
    }

    public function test_a_published_profile_keeps_its_required_fields(): void
    {
        $this->declare($this->mentor);
        $this->actingAsFresh($this->mentor)->putJson('/api/v1/mentorship/mentor-profile', $this->complete())->assertOk();
        $this->actingAsFresh($this->mentor)->postJson('/api/v1/mentorship/mentor-profile/publish')->assertOk();
        $this->actingAsFresh($this->mentor)->putJson('/api/v1/mentorship/mentor-profile', ['topics' => []])->assertUnprocessable();
        $this->assertSame(1, MentorProfile::where('user_id', $this->mentor->id)->first()->topics()->count());
    }

    public function test_pause_resume_and_archive(): void
    {
        $this->declare($this->mentor);
        $this->actingAsFresh($this->mentor)->putJson('/api/v1/mentorship/mentor-profile', $this->complete())->assertOk();
        $this->actingAsFresh($this->mentor)->postJson('/api/v1/mentorship/mentor-profile/pause')->assertUnprocessable();
        $this->actingAsFresh($this->mentor)->postJson('/api/v1/mentorship/mentor-profile/publish')->assertOk();
        $this->actingAsFresh($this->mentor)->postJson('/api/v1/mentorship/mentor-profile/pause')->assertOk()
            ->assertJsonPath('data.profile.status', 'paused')->assertJsonPath('data.profile.paused_reason', 'by_mentor');
        $this->actingAsFresh($this->mentor)->postJson('/api/v1/mentorship/mentor-profile/publish')->assertOk()->assertJsonPath('data.profile.status', 'published');
        $this->actingAsFresh($this->mentor)->postJson('/api/v1/mentorship/mentor-profile/archive')->assertOk()
            ->assertJsonPath('data.profile.status', 'archived')->assertJsonPath('data.profile.discoverable', false);
        $this->actingAsFresh($this->mentor)->postJson('/api/v1/mentorship/mentor-profile/archive')->assertUnprocessable();
    }

    public function test_a_hidden_profile_cannot_be_changed_or_published(): void
    {
        $this->declare($this->mentor);
        $this->actingAsFresh($this->mentor)->putJson('/api/v1/mentorship/mentor-profile', $this->complete())->assertOk();
        MentorProfile::where('user_id', $this->mentor->id)->update(['status' => 'hidden', 'hidden_reason' => 'Under review']);
        $this->actingAsFresh($this->mentor)->putJson('/api/v1/mentorship/mentor-profile', ['headline' => 'A new headline here'])->assertUnprocessable();
        $this->actingAsFresh($this->mentor)->postJson('/api/v1/mentorship/mentor-profile/publish')->assertUnprocessable();
        $this->actingAsFresh($this->mentor)->postJson('/api/v1/mentorship/mentor-profile/archive')->assertUnprocessable();
    }

    public function test_limits_and_validation(): void
    {
        $this->actingAsFresh($this->mentor)->putJson('/api/v1/mentorship/mentor-profile', ['max_active_mentees' => 21])->assertJsonValidationErrors('max_active_mentees');
        $this->actingAsFresh($this->mentor)->putJson('/api/v1/mentorship/mentor-profile', ['max_active_mentees' => 0])->assertJsonValidationErrors('max_active_mentees');
        $this->actingAsFresh($this->mentor)->putJson('/api/v1/mentorship/mentor-profile', ['experience_band' => 'forever'])->assertJsonValidationErrors('experience_band');
        MentorTopic::create(['slug' => 'ninth', 'name' => 'Ninth topic', 'description' => 'One more than the limit', 'status' => 'active']);
        $this->assertSame(9, MentorTopic::active()->count());
        $this->actingAsFresh($this->mentor)->putJson('/api/v1/mentorship/mentor-profile', ['topics' => MentorTopic::pluck('id')->all()])->assertJsonValidationErrors('topics');
        $this->actingAsFresh($this->mentor)->putJson('/api/v1/mentorship/mentor-profile', ['topics' => MentorTopic::limit(8)->pluck('id')->all()])->assertOk();
        $this->actingAsFresh($this->mentor)->putJson('/api/v1/mentorship/mentor-profile', ['languages' => ['00000000-0000-0000-0000-000000000000']])->assertJsonValidationErrors('languages');
        $this->actingAsFresh($this->mentor)->putJson('/api/v1/mentorship/mentor-profile', ['availability' => [['weekday' => 8, 'starts_at' => '10:00', 'ends_at' => '11:00']]])->assertJsonValidationErrors('availability.0.weekday');
        $this->actingAsFresh($this->mentor)->putJson('/api/v1/mentorship/mentor-profile', ['availability' => [['weekday' => 1, 'starts_at' => '10:00', 'ends_at' => '10:15']]])->assertJsonValidationErrors('availability.0.ends_at');
        $this->actingAsFresh($this->mentor)->putJson('/api/v1/mentorship/mentor-profile', ['availability' => [
            ['weekday' => 1, 'starts_at' => '10:00', 'ends_at' => '12:00'], ['weekday' => 1, 'starts_at' => '11:00', 'ends_at' => '13:00'],
        ]])->assertJsonValidationErrors('availability.1.starts_at');
        $tooMany = array_map(fn ($i) => ['weekday' => ($i % 7) + 1, 'starts_at' => sprintf('%02d:00', 6 + intdiv($i, 7) * 2), 'ends_at' => sprintf('%02d:00', 7 + intdiv($i, 7) * 2)], range(0, 14));
        $this->actingAsFresh($this->mentor)->putJson('/api/v1/mentorship/mentor-profile', ['availability' => $tooMany])->assertJsonValidationErrors('availability');
        $this->actingAsFresh($this->mentor)->putJson('/api/v1/mentorship/mentor-profile', ['headline' => '<b>Hi</b>'])->assertOk();
    }

    public function test_an_inactive_topic_can_stay_but_not_be_newly_chosen(): void
    {
        $topic = MentorTopic::active()->first();
        $this->actingAsFresh($this->mentor)->putJson('/api/v1/mentorship/mentor-profile', ['topics' => [$topic->id]])->assertOk();
        $topic->update(['status' => 'inactive']);
        $this->actingAsFresh($this->mentor)->putJson('/api/v1/mentorship/mentor-profile', ['topics' => [$topic->id]])->assertOk();
        $other = $this->user('mentor');
        $this->actingAsFresh($other)->putJson('/api/v1/mentorship/mentor-profile', ['topics' => [$topic->id]])->assertJsonValidationErrors('topics');
    }

    public function test_no_location_age_or_identity_fields_exist_or_are_accepted(): void
    {
        foreach (['mentor_profiles', 'mentor_availability_rules'] as $table) {
            foreach (['address', 'location', 'town', 'district_id', 'date_of_birth', 'nrc', 'gender', 'phone', 'email'] as $column) {
                $this->assertFalse(Schema::hasColumn($table, $column), "{$table}.{$column}");
            }
        }
        $this->actingAsFresh($this->mentor)->putJson('/api/v1/mentorship/mentor-profile', ['address' => 'Plot 1, Cairo Road', 'date_of_birth' => '1990-01-01', 'headline' => 'Mentor in finance'])->assertOk();
        $this->assertSame(1, MentorProfile::count());
    }

    public function test_the_preview_shows_no_contact_details_or_times(): void
    {
        $this->declare($this->mentor);
        $this->actingAsFresh($this->mentor)->getJson('/api/v1/mentorship/mentor-profile/preview')->assertNotFound();
        $this->actingAsFresh($this->mentor)->putJson('/api/v1/mentorship/mentor-profile', $this->complete())->assertOk();
        $preview = $this->actingAsFresh($this->mentor)->getJson('/api/v1/mentorship/mentor-profile/preview')->assertOk()
            ->assertJsonPath('data.display_name', $this->mentor->full_name)->assertJsonPath('data.available_days', [2])->json('data');
        $this->assertStringNotContainsString($this->mentor->email, json_encode($preview));
        $this->assertStringNotContainsString('17:00', json_encode($preview));
        $this->assertArrayNotHasKey('max_active_mentees', $preview);
    }

    public function test_losing_the_mentor_role_pauses_the_profile(): void
    {
        $this->declare($this->mentor);
        $this->actingAsFresh($this->mentor)->putJson('/api/v1/mentorship/mentor-profile', $this->complete())->assertOk();
        $this->actingAsFresh($this->mentor)->postJson('/api/v1/mentorship/mentor-profile/publish')->assertOk();

        $admin = $this->user('iaz_admin');
        $this->actingAsFresh($admin)->putJson("/api/v1/admin/users/{$this->mentor->id}/roles", ['roles' => ['youth']])->assertOk();
        $profile = MentorProfile::where('user_id', $this->mentor->id)->first();
        $this->assertSame('paused', $profile->status);
        $this->assertSame('role_removed', $profile->paused_reason);
        $this->assertTrue(AuditLog::where('action', 'mentorship.profile.paused')->where('actor_id', $admin->id)->exists());
        $this->actingAsFresh($this->mentor)->getJson('/api/v1/mentorship/mentor-profile')->assertForbidden();
    }

    public function test_time_zone_setting(): void
    {
        $youth = $this->user('youth');
        $this->actingAsFresh($youth)->getJson('/api/v1/me/time-zone')->assertOk()->assertJsonPath('data.time_zone', 'Africa/Lusaka');
        $this->actingAsFresh($youth)->putJson('/api/v1/me/time-zone', ['time_zone' => 'Mars/Olympus'])->assertJsonValidationErrors('time_zone');
        $this->actingAsFresh($youth)->putJson('/api/v1/me/time-zone', ['time_zone' => 'Africa/Johannesburg'])->assertOk()->assertJsonPath('data.time_zone', 'Africa/Johannesburg');
        $this->assertSame('Africa/Johannesburg', $youth->fresh()->time_zone);
        $this->assertSame(1, AuditLog::where('action', 'account.time_zone_changed')->count());
    }

    public function test_the_adult_declaration_is_once_and_must_be_confirmed(): void
    {
        $youth = $this->user('youth');
        $this->actingAsFresh($youth)->postJson('/api/v1/mentorship/adult-declaration', [])->assertJsonValidationErrors('confirm');
        $this->declare($youth);
        $first = $youth->fresh()->mentorship_adult_declared_at;
        $this->travel(1)->days();
        $this->declare($youth);
        $this->assertTrue($first->equalTo($youth->fresh()->mentorship_adult_declared_at));
        $this->assertSame(1, AuditLog::where('action', 'mentorship.adult_declared')->count());
    }

    public function test_staff_maintain_the_topics_catalogue(): void
    {
        $this->actingAsFresh($this->user('iaz_staff'))->postJson('/api/v1/admin/mentorship/topics', ['name' => 'Public speaking', 'description' => 'Presenting with confidence'])->assertForbidden();
        $admin = $this->user('iaz_admin');
        $id = $this->actingAsFresh($admin)->postJson('/api/v1/admin/mentorship/topics', ['name' => 'Public speaking', 'description' => 'Presenting with confidence'])
            ->assertCreated()->assertJsonPath('data.slug', 'public-speaking')->json('data.id');
        $this->actingAsFresh($admin)->postJson('/api/v1/admin/mentorship/topics', ['name' => 'Public speaking', 'description' => 'Again'])->assertJsonValidationErrors('name');
        $this->actingAsFresh($admin)->patchJson("/api/v1/admin/mentorship/topics/{$id}", ['status' => 'inactive'])->assertOk();
        $this->actingAsFresh($this->user('youth'))->getJson('/api/v1/mentorship/topics')->assertJsonCount(8, 'data');
        $this->assertSame(2, AuditLog::where('action', 'like', 'mentorship.topic.%')->count());
    }

    public function test_the_data_download_includes_mentorship_and_deletion_removes_it(): void
    {
        $person = $this->user('youth', 'mentor');
        $this->declare($person);
        $this->actingAsFresh($person)->putJson('/api/v1/mentorship/mentor-profile', $this->complete())->assertOk();
        $this->actingAsFresh($person)->getJson('/api/v1/me/data-export')->assertOk()
            ->assertJsonPath('mentorship.time_zone', 'Africa/Lusaka')
            ->assertJsonPath('mentorship.profile.headline', 'Software engineer helping graduates into tech')
            ->assertJsonPath('mentorship.profile.availability.0.weekday', 2);

        $profileId = MentorProfile::where('user_id', $person->id)->value('id');
        app(AccountDeletionService::class)->delete($person);
        $this->assertSame(0, MentorProfile::count());
        $this->assertSame(0, DB::table('mentor_profile_topics')->where('mentor_profile_id', $profileId)->count());
        $this->assertSame(0, DB::table('mentor_availability_rules')->where('mentor_profile_id', $profileId)->count());
    }
}
