<?php

namespace Tests\Feature\Opportunities;

use App\Models\User;
use App\Modules\Cvs\Models\CvVersion;
use App\Modules\Talent\Models\Province;
use App\Modules\Talent\Models\TalentExperience;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Documents\DocumentsTestCase;

/** Shared set-up for the M3.9 tests (D-128): a verified organisation with an owner and a published posting. */
abstract class M39TestCase extends DocumentsTestCase
{
    protected User $owner;

    protected string $org;

    protected string $posting;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = User::factory()->withRoles('employer')->create();
        $this->org = $this->actingAs($this->owner)->postJson('/api/v1/employer/organisations', ['name' => 'Copperbelt Solar Ltd', 'type' => 'company', 'contact_email' => 'hiring@solar.example'])
            ->assertCreated()->json('data.id');
        DB::table('organisations')->where('id', $this->org)->update(['verification_status' => 'pending']);
        DB::table('organisations')->where('id', $this->org)->update(['verification_status' => 'verified', 'verified_at' => now(), 'verification_expires_at' => now()->addYear()]);
        $this->posting = $this->publishPosting($this->owner);
    }

    /** @param array<string, mixed> $overrides */
    protected function draftPosting(User $creator, array $overrides = [], int $days = 30): string
    {
        return $this->actingAs($creator)->postJson("/api/v1/employer/organisations/{$this->org}/postings", $overrides + [
            'type' => 'job', 'title' => 'Solar technician', 'description' => 'Install systems.', 'responsibilities' => 'Install panels.',
            'requirements' => 'A certificate.', 'experience_level' => 'entry', 'province_id' => Province::where('slug', 'copperbelt')->value('id'),
            'work_arrangement' => 'on_site', 'employment_type' => 'full_time', 'openings' => 1,
            'closing_date' => now('Africa/Lusaka')->addDays($days)->toDateString(),
        ])->assertCreated()->json('data.id');
    }

    /** @param array<string, mixed> $overrides */
    protected function publishPosting(User $creator, array $overrides = [], int $days = 30): string
    {
        $id = $this->draftPosting($creator, $overrides, $days);
        $this->actingAs($creator)->postJson("/api/v1/employer/organisations/{$this->org}/postings/{$id}/publish", ['confirm_no_fees' => true])->assertOk();

        return $id;
    }

    protected function postingUrl(?string $posting = null): string
    {
        return "/api/v1/employer/organisations/{$this->org}/postings/".($posting ?? $this->posting);
    }

    /** A young person who has applied to the posting. @return array{0: User, 1: string} */
    protected function applied(?string $posting = null): array
    {
        $user = $this->youth();
        $this->saveProfile($user)->assertSuccessful();
        (new TalentExperience)->forceFill(['user_id' => $user->id, 'type' => 'employment', 'title' => 'Electrician', 'organisation' => 'ZESCO',
            'start_date' => '2023-01-01', 'is_current' => true, 'position' => 0])->save();
        $cv = $this->actingAs($user)->postJson('/api/v1/me/cvs', ['title' => 'Technician CV', 'template' => 'classic'])->assertCreated()->json('data.id');
        $this->actingAs($user)->postJson("/api/v1/me/cvs/{$cv}/versions")->assertCreated();
        $id = $this->actingAs($user)->postJson('/api/v1/me/applications', ['posting_id' => $posting ?? $this->posting, 'cv_version_id' => CvVersion::where('cv_id', $cv)->value('id')])
            ->assertCreated()->json('data.id');

        return [$user, $id];
    }

    /** @return list<array<string, mixed>> */
    protected function notices(User $user, string $workspace): array
    {
        return $this->actingAs($user)->getJson("/api/v1/me/notifications?workspace={$workspace}")->assertOk()->json('data');
    }
}
