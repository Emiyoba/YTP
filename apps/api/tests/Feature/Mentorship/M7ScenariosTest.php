<?php

namespace Tests\Feature\Mentorship;

use App\Models\User;
use App\Modules\Mentorship\Models\MentorAffiliation;
use App\Modules\Mentorship\Models\MentorProfile;
use App\Modules\Mentorship\Models\Mentorship;
use App\Modules\Mentorship\Models\MentorshipMaterialShare;
use App\Modules\Mentorship\Models\OrganisationMemberPermission as Key;
use App\Modules\Opportunities\Models\Organisation;
use App\Modules\Opportunities\Models\OrganisationMember;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Tests\Feature\Documents\DocumentsTestCase;

/**
 * M7.11 (M7_11_PLAN V5, M7_PLAN §7 "Added"): two scenarios that cross stages.
 *  - A member removed from an organisation loses its mentorship library at once, including a file link
 *    they were given before the removal.
 *  - A mentor who leaves an organisation keeps their own materials and their mentorships.
 */
class M7ScenariosTest extends DocumentsTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        RateLimiter::for('mentorship-writes', fn () => Limit::none());
        RateLimiter::for('documents-upload', fn () => Limit::none());
        $this->travelTo(CarbonImmutable::parse('2027-01-11 06:00:00', 'UTC'));
    }

    /** A verified organisation that offers mentorship; its owner holds the content manager key. @return array{0: Organisation, 1: User} */
    private function organisation(): array
    {
        $owner = $this->user('employer');
        $org = Organisation::create(['name' => 'Kabwe Mentors', 'type' => 'ngo', 'contact_email' => 'kabwe@example.org']);
        DB::table('organisations')->where('id', $org->id)->update(['verification_status' => 'pending']);
        DB::table('organisations')->where('id', $org->id)->update(['verification_status' => 'verified', 'verified_at' => now(),
            'verification_expires_at' => now()->addYear(), 'mentorship_mode' => 'offers']);
        $this->member($org, $owner, 'owner');

        return [$org->refresh(), $owner];
    }

    private function member(Organisation $org, User $user, string $role): OrganisationMember
    {
        $member = OrganisationMember::create(['organisation_id' => $org->id, 'user_id' => $user->id, 'role' => $role, 'joined_at' => now()]);
        Key::create(['organisation_member_id' => $member->id, 'permission' => Key::CONTENT_MANAGER, 'granted_by' => $user->id, 'granted_at' => now()]);

        return $member;
    }

    private function orgUrl(Organisation $org, string $path): string
    {
        return "/api/v1/employer/organisations/{$org->id}/mentorship/{$path}";
    }

    private function mentor(): User
    {
        $mentor = $this->user('mentor', 'youth');
        $mentor->forceFill(['mentorship_adult_declared_at' => now()])->save();
        $profile = MentorProfile::create(['user_id' => $mentor->id, 'headline' => 'Engineer mentoring graduates', 'bio' => str_repeat('Experienced mentor. ', 3),
            'max_active_mentees' => 5, 'discoverable' => true]);
        $profile->forceFill(['status' => 'published', 'published_at' => now()])->save();

        return $mentor;
    }

    private function mentorship(User $mentor, ?Organisation $through = null): Mentorship
    {
        $mentee = $this->user('youth');
        $mentee->forceFill(['mentorship_adult_declared_at' => now()])->save();

        return Mentorship::create(['mentor_id' => $mentor->id, 'mentee_id' => $mentee->id, 'status' => 'active', 'started_at' => now(), 'organisation_id' => $through?->id]);
    }

    public function test_a_removed_member_loses_the_organisation_library_at_once_including_links_given_before(): void
    {
        [$org, $owner] = $this->organisation();
        $manager = $this->user('employer');
        $member = $this->member($org, $manager, 'recruiter');
        $material = $this->actingAsFresh($manager)->post($this->orgUrl($org, 'library'), [
            'kind' => 'file', 'title' => 'Workplace safety basics', 'usage' => 'own', 'file' => $this->file('guide.pdf', $this->pdfBytes('Guide')),
        ], ['Accept' => 'application/json'])->assertCreated()->json('data.id');
        $url = $this->actingAsFresh($manager)->postJson($this->orgUrl($org, "library/{$material}/download"))->assertOk()->json('data.url');
        $this->actingAsFresh($manager)->get($url)->assertOk();

        $this->actingAsFresh($owner)->deleteJson("/api/v1/employer/organisations/{$org->id}/members/{$member->id}")->assertSuccessful();

        $this->assertSame(0, Key::where('organisation_member_id', $member->id)->count());
        $this->actingAsFresh($manager)->getJson($this->orgUrl($org, 'library'))->assertNotFound();
        $this->actingAsFresh($manager)->getJson($this->orgUrl($org, "library/{$material}"))->assertNotFound();
        $this->actingAsFresh($manager)->postJson($this->orgUrl($org, "library/{$material}/download"))->assertNotFound();
        // The link they were given before is still signed and unexpired, but it no longer opens for them.
        $this->actingAsFresh($manager)->get($url)->assertNotFound();
        // The organisation keeps the file.
        $this->actingAsFresh($owner)->get($url)->assertOk();
    }

    public function test_a_mentor_leaving_an_organisation_keeps_their_own_materials_and_mentorships(): void
    {
        [$org] = $this->organisation();
        $mentor = $this->mentor();
        $affiliation = MentorAffiliation::create(['organisation_id' => $org->id, 'user_id' => $mentor->id, 'status' => 'active', 'invited_at' => now(), 'expires_at' => now()->addDays(14)]);
        $direct = $this->mentorship($mentor);
        $through = $this->mentorship($mentor, $org);
        $own = $this->actingAsFresh($mentor)->postJson('/api/v1/mentorship/library', ['kind' => 'link', 'title' => 'Interview practice video', 'usage' => 'open_licence',
            'licence' => 'CC BY 4.0', 'url' => 'https://videos.example.org/interviews'])->assertCreated()->json('data.id');
        $this->actingAsFresh($mentor)->postJson("/api/v1/mentorship/library/{$own}/shares", ['mentorship_ids' => [$direct->id, $through->id]])->assertOk();

        $this->actingAsFresh($mentor)->postJson("/api/v1/mentorship/affiliations/{$affiliation->id}/leave")->assertOk();

        $this->assertSame('ended', $affiliation->fresh()->status);
        $this->assertSame(['active', 'active'], [$direct->fresh()->status, $through->fresh()->status]);
        $this->actingAsFresh($mentor)->getJson('/api/v1/mentorship/library')->assertOk()->assertJsonFragment(['id' => $own]);
        $this->actingAsFresh($mentor)->putJson("/api/v1/mentorship/library/{$own}", ['title' => 'Interview practice', 'usage' => 'open_licence', 'licence' => 'CC BY 4.0'])->assertOk();
        foreach ([$direct, $through] as $m) {
            $share = MentorshipMaterialShare::where('mentorship_id', $m->id)->value('id');
            $this->actingAsFresh($m->mentee)->postJson("/api/v1/mentorship/material-shares/{$share}/download")->assertOk()
                ->assertJsonPath('data.url', 'https://videos.example.org/interviews');
        }
        $this->actingAsFresh($mentor)->getJson("/api/v1/mentorship/mentorships/{$through->id}")->assertOk();
    }
}
