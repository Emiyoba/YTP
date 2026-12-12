<?php

namespace Tests\Feature\Mentorship;

use App\Models\User;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Identity\Services\AccountDeletionService;
use App\Modules\Mentorship\Models\MentorAffiliation;
use App\Modules\Mentorship\Models\MentorProfile;
use App\Modules\Mentorship\Models\MentorTopic;
use App\Modules\Mentorship\Models\OrganisationMemberPermission as Key;
use App\Modules\Opportunities\Models\Organisation;
use App\Modules\Opportunities\Models\OrganisationMember;
use App\Modules\Opportunities\Notifications\OpportunityNotice;
use App\Modules\Talent\Models\Language;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Identity\IdentityTestCase;

/** M7.3 (M7_3_PLAN, D-151): organisational participation in mentorship. */
class OrganisationMentorshipTest extends IdentityTestCase
{
    private User $owner;

    private User $recruiter;

    private Organisation $org;

    private OrganisationMember $ownerMember;

    private OrganisationMember $recruiterMember;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->owner = $this->user('employer');
        $this->recruiter = $this->user('employer');
        $this->org = $this->organisation('Lusaka Youth Trust');
        $this->ownerMember = OrganisationMember::create(['organisation_id' => $this->org->id, 'user_id' => $this->owner->id, 'role' => 'owner', 'joined_at' => now()]);
        $this->recruiterMember = OrganisationMember::create(['organisation_id' => $this->org->id, 'user_id' => $this->recruiter->id, 'role' => 'recruiter', 'joined_at' => now()]);
    }

    private function organisation(string $name, bool $verified = true): Organisation
    {
        $org = Organisation::create(['name' => $name, 'type' => 'ngo', 'contact_email' => 'trust@example.org']);
        if ($verified) {
            DB::table('organisations')->where('id', $org->id)->update(['verification_status' => 'pending']);
            DB::table('organisations')->where('id', $org->id)->update(['verification_status' => 'verified', 'verified_at' => now(), 'verification_expires_at' => now()->addMonths(12)]);
            $org->refresh();
        }

        return $org;
    }

    private function url(string $path = ''): string
    {
        return "/api/v1/employer/organisations/{$this->org->id}/mentorship{$path}";
    }

    private function grant(OrganisationMember $member, string ...$keys): void
    {
        foreach ($keys as $key) {
            Key::create(['organisation_member_id' => $member->id, 'permission' => $key, 'granted_by' => $this->owner->id, 'granted_at' => now()]);
        }
    }

    private function mentor(bool $declared = true, bool $published = true): User
    {
        $mentor = $this->user('mentor');
        if ($declared) {
            $mentor->forceFill(['mentorship_adult_declared_at' => now()])->save();
        }
        $profile = MentorProfile::create(['user_id' => $mentor->id, 'headline' => 'Engineer mentoring graduates', 'bio' => str_repeat('Experienced mentor. ', 3)]);
        if ($published) {
            $profile->forceFill(['status' => 'published'])->save();
        }

        return $mentor;
    }

    private function readyOrg(): void
    {
        $this->grant($this->ownerMember, Key::ADMIN, Key::COORDINATOR);
        $this->actingAsFresh($this->owner)->putJson($this->url('/mode'), ['mode' => 'offers'])->assertOk();
    }

    private function invite(string $email): void
    {
        $this->actingAsFresh($this->owner)->postJson($this->url('/affiliations'), ['email' => $email])->assertStatus(202);
    }

    public function test_non_members_get_404_and_members_see_their_keys(): void
    {
        $this->actingAsFresh($this->user('employer'))->getJson($this->url())->assertNotFound();
        $this->actingAsFresh($this->recruiter)->getJson($this->url())->assertOk()
            ->assertJsonPath('data.your_keys', [])->assertJsonPath('data.organisation.mode', 'none');
    }

    public function test_no_key_is_implied_by_ownership_or_membership(): void
    {
        $this->actingAsFresh($this->owner)->putJson($this->url('/mode'), ['mode' => 'offers'])->assertForbidden();
        $this->actingAsFresh($this->recruiter)->putJson($this->url('/profile'), ['summary' => str_repeat('We mentor graduates. ', 3)])->assertForbidden();
        $this->actingAsFresh($this->owner)->postJson($this->url('/affiliations'), ['email' => 'x@example.org'])->assertForbidden();
    }

    public function test_who_may_give_which_keys(): void
    {
        // The owner gives themselves the administrator key, then other keys to themselves and to the recruiter.
        $this->actingAsFresh($this->owner)->putJson($this->url("/permissions/{$this->ownerMember->id}"), ['keys' => [Key::ADMIN, Key::COORDINATOR]])->assertOk();
        $this->actingAsFresh($this->owner)->putJson($this->url("/permissions/{$this->recruiterMember->id}"), ['keys' => [Key::PROGRAMME_MANAGER]])->assertOk();
        // A recruiter cannot give keys.
        $this->actingAsFresh($this->recruiter)->putJson($this->url("/permissions/{$this->ownerMember->id}"), ['keys' => [Key::ADMIN]])->assertForbidden();
        // Only owners give the administrator key, even an administrator who is not an owner cannot.
        $this->actingAsFresh($this->owner)->putJson($this->url("/permissions/{$this->recruiterMember->id}"), ['keys' => [Key::ADMIN]])->assertOk();
        $other = $this->user('employer');
        $otherMember = OrganisationMember::create(['organisation_id' => $this->org->id, 'user_id' => $other->id, 'role' => 'recruiter', 'joined_at' => now()]);
        $this->actingAsFresh($this->recruiter)->putJson($this->url("/permissions/{$otherMember->id}"), ['keys' => [Key::ADMIN]])->assertForbidden();
        $this->actingAsFresh($this->recruiter)->putJson($this->url("/permissions/{$otherMember->id}"), ['keys' => [Key::CONTENT_MANAGER]])->assertOk();
        // A non-owner administrator cannot change their own keys.
        $this->actingAsFresh($this->recruiter)->putJson($this->url("/permissions/{$this->recruiterMember->id}"), ['keys' => [Key::ADMIN, Key::REPORTING]])->assertForbidden();
        $this->actingAsFresh($this->owner)->putJson($this->url("/permissions/{$this->recruiterMember->id}"), ['keys' => ['mentorship.everything']])->assertJsonValidationErrors('keys.0');
        $this->assertSame(4, AuditLog::where('action', 'mentorship.organisation.permissions_changed')->count());
    }

    public function test_removing_a_member_removes_their_keys(): void
    {
        $this->grant($this->recruiterMember, Key::COORDINATOR);
        $this->recruiterMember->delete();
        $this->assertSame(0, Key::where('organisation_member_id', $this->recruiterMember->id)->count());
    }

    public function test_profile_publishing_needs_verification_mode_and_fields(): void
    {
        $this->grant($this->ownerMember, Key::ADMIN);
        $this->actingAsFresh($this->owner)->putJson($this->url('/profile'), ['summary' => str_repeat('We mentor graduates in Lusaka. ', 2)])->assertOk()
            ->assertJsonPath('data.missing', ['at least one mentoring topic', 'at least one language']);
        $this->actingAsFresh($this->owner)->putJson($this->url('/profile'), ['topics' => [MentorTopic::active()->value('id')], 'languages' => [Language::firstOrCreate(['slug' => 'english'], ['name' => 'English', 'status' => 'active'])->id]])->assertOk();
        $this->actingAsFresh($this->owner)->postJson($this->url('/profile/publish'))->assertUnprocessable(); // mode none
        $this->actingAsFresh($this->owner)->putJson($this->url('/mode'), ['mode' => 'offers'])->assertOk();

        $this->org->forceFill(['verified_at' => now()->subYear(), 'verification_expires_at' => now()->subDay()])->save(); // verification lapsed
        $this->actingAsFresh($this->owner)->postJson($this->url('/profile/publish'))->assertUnprocessable()->assertJsonValidationErrors('profile');
        $this->org->forceFill(['verification_expires_at' => now()->addMonth()])->save();
        $this->actingAsFresh($this->owner)->postJson($this->url('/profile/publish'))->assertOk()->assertJsonPath('data.visible', true);

        // Suspension hides it (J3); lifting it restores it.
        $this->org->forceFill(['suspended_at' => now()])->save();
        $this->actingAsFresh($this->owner)->getJson($this->url())->assertJsonPath('data.visible', false)->assertJsonPath('data.profile.status', 'published');
        $this->org->forceFill(['suspended_at' => null])->save();
        $this->actingAsFresh($this->owner)->getJson($this->url())->assertJsonPath('data.visible', true);
        // Lost verification hides it too.
        $this->org->forceFill(['verified_at' => now()->subYear(), 'verification_expires_at' => now()->subDay()])->save();
        $this->actingAsFresh($this->owner)->getJson($this->url())->assertJsonPath('data.visible', false);
    }

    public function test_an_invitation_to_a_non_mentor_says_the_same_and_sends_nothing(): void
    {
        $this->readyOrg();
        $youth = $this->user('youth');
        $notMentor = $this->actingAsFresh($this->owner)->postJson($this->url('/affiliations'), ['email' => $youth->email])->assertStatus(202)->json('data.message');
        $nobody = $this->actingAsFresh($this->owner)->postJson($this->url('/affiliations'), ['email' => 'nobody@example.org'])->assertStatus(202)->json('data.message');
        $mentor = $this->mentor();
        $real = $this->actingAsFresh($this->owner)->postJson($this->url('/affiliations'), ['email' => strtoupper($mentor->email)])->assertStatus(202)->json('data.message');
        $this->assertSame($real, $notMentor);
        $this->assertSame($real, $nobody);
        $this->assertSame(1, MentorAffiliation::count());
        Notification::assertSentTo($mentor, OpportunityNotice::class, fn ($n) => $n->kind === 'mentor_affiliation_invited' && $n->workspace === 'mentorship' && $n->channels === ['mail', 'database']);
        Notification::assertNotSentTo($youth, OpportunityNotice::class);
    }

    public function test_inviting_needs_offers_mode_verification_and_no_suspension(): void
    {
        $this->grant($this->ownerMember, Key::ADMIN, Key::COORDINATOR);
        $mentor = $this->mentor();
        $this->actingAsFresh($this->owner)->postJson($this->url('/affiliations'), ['email' => $mentor->email])->assertJsonValidationErrors('email');
        $this->actingAsFresh($this->owner)->putJson($this->url('/mode'), ['mode' => 'supports'])->assertOk();
        $this->actingAsFresh($this->owner)->postJson($this->url('/affiliations'), ['email' => $mentor->email])->assertJsonValidationErrors('email');
        $this->actingAsFresh($this->owner)->putJson($this->url('/mode'), ['mode' => 'offers'])->assertOk();
        $this->org->forceFill(['suspended_at' => now()])->save();
        $this->actingAsFresh($this->owner)->postJson($this->url('/affiliations'), ['email' => $mentor->email])->assertJsonValidationErrors('email');
        $this->assertSame(0, MentorAffiliation::count());
    }

    public function test_a_mentor_accepts_shows_and_leaves_without_becoming_a_member(): void
    {
        $this->readyOrg();
        $mentor = $this->mentor();
        $this->invite($mentor->email);
        $id = MentorAffiliation::value('id');

        $this->actingAsFresh($mentor)->getJson('/api/v1/mentorship/affiliations')->assertOk()
            ->assertJsonPath('data.0.status', 'invited')->assertJsonPath('data.0.organisation.name', 'Lusaka Youth Trust');
        $this->actingAsFresh($mentor)->postJson("/api/v1/mentorship/affiliations/{$id}/accept")->assertOk()->assertJsonPath('data.0.status', 'active');
        $this->assertFalse(OrganisationMember::where('organisation_id', $this->org->id)->where('user_id', $mentor->id)->exists());
        Notification::assertSentTo($this->owner, OpportunityNotice::class, fn ($n) => $n->kind === 'mentor_affiliation_accepted' && $n->workspace === 'employer');

        // No access to the organisation's workspace (J1).
        $this->actingAsFresh($mentor)->getJson("/api/v1/employer/organisations/{$this->org->id}")->assertForbidden();
        $this->actingAsFresh($mentor)->getJson($this->url())->assertForbidden();

        $this->actingAsFresh($mentor)->putJson("/api/v1/mentorship/affiliations/{$id}/show", ['show_on_profile' => false])->assertOk()->assertJsonPath('data.0.show_on_profile', false);
        $this->actingAsFresh($mentor)->postJson("/api/v1/mentorship/affiliations/{$id}/leave")->assertOk()->assertJsonPath('data.0.status', 'ended');
        $this->assertSame('by_mentor', MentorAffiliation::find($id)->end_reason);
        $this->assertTrue(AuditLog::where('action', 'mentorship.affiliation.ended')->exists());
    }

    public function test_accepting_needs_the_adult_declaration_and_respects_the_mentor_limit(): void
    {
        $this->readyOrg();
        $mentor = $this->mentor(declared: false);
        $this->invite($mentor->email);
        $id = MentorAffiliation::value('id');
        $this->actingAsFresh($mentor)->postJson("/api/v1/mentorship/affiliations/{$id}/accept")->assertJsonValidationErrors('affiliation');

        $mentor->forceFill(['mentorship_adult_declared_at' => now()])->save();
        for ($i = 0; $i < MentorAffiliation::MAX_PER_MENTOR; $i++) {
            MentorAffiliation::create(['organisation_id' => $this->organisation("Other {$i}")->id, 'user_id' => $mentor->id, 'status' => 'active', 'invited_at' => now(), 'expires_at' => now()->addDays(14)]);
        }
        $this->actingAsFresh($mentor)->postJson("/api/v1/mentorship/affiliations/{$id}/accept")->assertJsonValidationErrors('limit');
    }

    public function test_decline_revoke_end_and_expiry(): void
    {
        $this->readyOrg();
        $a = $this->mentor();
        $b = $this->mentor();
        $c = $this->mentor();
        foreach ([$a, $b, $c] as $m) {
            $this->invite($m->email);
        }
        $idOf = fn (User $u) => MentorAffiliation::where('user_id', $u->id)->value('id');

        $this->actingAsFresh($a)->postJson("/api/v1/mentorship/affiliations/{$idOf($a)}/decline")->assertOk()->assertJsonPath('data.0.status', 'declined');
        $this->actingAsFresh($this->owner)->postJson($this->url("/affiliations/{$idOf($b)}/revoke"))->assertOk();
        $this->actingAsFresh($b)->postJson("/api/v1/mentorship/affiliations/{$idOf($b)}/accept")->assertNotFound();

        $this->actingAsFresh($c)->postJson("/api/v1/mentorship/affiliations/{$idOf($c)}/accept")->assertOk();
        $this->actingAsFresh($this->owner)->postJson($this->url("/affiliations/{$idOf($c)}/end"))->assertOk();
        $this->assertSame('by_organisation', MentorAffiliation::find($idOf($c))->end_reason);
        Notification::assertSentTo($c, OpportunityNotice::class, fn ($n) => $n->kind === 'mentor_affiliation_ended');

        // Expiry after 14 days; then a new invitation can be sent.
        $d = $this->mentor();
        $this->invite($d->email);
        $this->travel(15)->days();
        $this->actingAsFresh($d)->postJson("/api/v1/mentorship/affiliations/{$idOf($d)}/accept")->assertNotFound();
        $this->artisan('ytp:mentor-affiliations-expire')->assertSuccessful();
        $this->assertSame('expired', MentorAffiliation::where('user_id', $d->id)->value('status'));
        $this->invite($d->email);
        $this->assertSame(1, MentorAffiliation::where('user_id', $d->id)->where('status', 'invited')->count());
    }

    public function test_one_open_invitation_per_pair_and_the_organisation_limit(): void
    {
        $this->readyOrg();
        $mentor = $this->mentor();
        $this->invite($mentor->email);
        $this->actingAsFresh($this->owner)->postJson($this->url('/affiliations'), ['email' => $mentor->email])->assertJsonValidationErrors('email');

        for ($i = 1; $i < MentorAffiliation::MAX_PER_ORGANISATION; $i++) {
            MentorAffiliation::create(['organisation_id' => $this->org->id, 'user_id' => $this->user('youth')->id, 'status' => 'active', 'invited_at' => now(), 'expires_at' => now()->addDays(14)]);
        }
        $this->actingAsFresh($this->owner)->postJson($this->url('/affiliations'), ['email' => $this->mentor()->email])->assertJsonValidationErrors('limit');

        $this->expectException(QueryException::class);
        MentorAffiliation::create(['organisation_id' => $this->org->id, 'user_id' => $mentor->id, 'status' => 'active', 'invited_at' => now(), 'expires_at' => now()->addDays(14)]);
    }

    public function test_stopping_offers_needs_no_open_affiliations(): void
    {
        $this->readyOrg();
        $this->invite($this->mentor()->email);
        $this->actingAsFresh($this->owner)->putJson($this->url('/mode'), ['mode' => 'none'])->assertJsonValidationErrors('mode');
    }

    public function test_losing_the_mentor_role_ends_affiliations(): void
    {
        $this->readyOrg();
        $active = $this->mentor();
        $this->invite($active->email);
        $this->actingAsFresh($active)->postJson('/api/v1/mentorship/affiliations/'.MentorAffiliation::value('id').'/accept')->assertOk();

        $admin = $this->user('iaz_admin');
        $this->actingAsFresh($admin)->putJson("/api/v1/admin/users/{$active->id}/roles", ['roles' => ['youth']])->assertOk();
        $row = MentorAffiliation::where('user_id', $active->id)->first();
        $this->assertSame('ended', $row->status);
        $this->assertSame('role_removed', $row->end_reason);
    }

    public function test_previews_show_only_consenting_published_mentors_and_visible_organisations(): void
    {
        $this->readyOrg();
        $this->actingAsFresh($this->owner)->putJson($this->url('/profile'), [
            'summary' => str_repeat('We mentor graduates in Lusaka. ', 2),
            'topics' => [MentorTopic::active()->value('id')], 'languages' => [Language::firstOrCreate(['slug' => 'english'], ['name' => 'English', 'status' => 'active'])->id],
        ])->assertOk();
        $this->actingAsFresh($this->owner)->postJson($this->url('/profile/publish'))->assertOk();

        $shown = $this->mentor();
        $hidden = $this->mentor();
        $draft = $this->mentor(published: false);
        foreach ([$shown, $hidden, $draft] as $m) {
            $this->invite($m->email);
            $this->actingAsFresh($m)->postJson('/api/v1/mentorship/affiliations/'.MentorAffiliation::where('user_id', $m->id)->value('id').'/accept')->assertOk();
        }
        $this->actingAsFresh($hidden)->putJson('/api/v1/mentorship/affiliations/'.MentorAffiliation::where('user_id', $hidden->id)->value('id').'/show', ['show_on_profile' => false])->assertOk();

        $this->actingAsFresh($this->owner)->getJson($this->url('/profile/preview'))->assertOk()
            ->assertJsonCount(1, 'data.mentors')->assertJsonPath('data.mentors.0.name', $shown->full_name);
        $this->actingAsFresh($shown)->getJson('/api/v1/mentorship/mentor-profile/preview')->assertJsonPath('data.organisations', ['Lusaka Youth Trust']);
        $this->actingAsFresh($hidden)->getJson('/api/v1/mentorship/mentor-profile/preview')->assertJsonPath('data.organisations', []);

        $this->org->forceFill(['suspended_at' => now()])->save();
        $this->actingAsFresh($shown)->getJson('/api/v1/mentorship/mentor-profile/preview')->assertJsonPath('data.organisations', []);
    }

    public function test_data_download_deletion_and_no_location_columns(): void
    {
        $this->readyOrg();
        $mentor = $this->user('youth', 'mentor');
        $mentor->forceFill(['mentorship_adult_declared_at' => now()])->save();
        MentorProfile::create(['user_id' => $mentor->id, 'headline' => 'Mentor']);
        $this->invite($mentor->email);
        $this->actingAsFresh($mentor)->getJson('/api/v1/me/data-export')->assertOk()
            ->assertJsonPath('mentorship.affiliations.0.organisation', 'Lusaka Youth Trust')->assertJsonPath('mentorship.affiliations.0.status', 'invited');

        app(AccountDeletionService::class)->delete($mentor);
        $this->assertSame(0, MentorAffiliation::count());

        foreach (['organisation_mentorship_profiles', 'mentor_affiliations', 'organisation_member_permissions'] as $table) {
            foreach (['address', 'location', 'town', 'phone', 'contact_phone', 'date_of_birth', 'nrc', 'gender'] as $column) {
                $this->assertFalse(Schema::hasColumn($table, $column), "{$table}.{$column}");
            }
        }
    }
}
