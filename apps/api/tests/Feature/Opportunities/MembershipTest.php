<?php

namespace Tests\Feature\Opportunities;

use App\Models\User;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Identity\Models\Role;
use App\Modules\Identity\Services\AccountDeletionService;
use App\Modules\Opportunities\Models\Organisation;
use App\Modules\Opportunities\Models\OrganisationInvitation;
use App\Modules\Opportunities\Models\OrganisationMember;
use App\Modules\Opportunities\Notifications\OrganisationInvitationNotification;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;

/**
 * M3.1 (D-102): membership. Owners invite by email; the person signed in with that verified address
 * accepts (with the Employer role) or declines; owners change roles and remove members; anyone can
 * leave; the last owner can never go. Account deletion hands ownership on.
 */
class MembershipTest extends OrganisationTest
{
    private const URL = '/api/v1/employer/organisations';

    private function invite(User $owner, string $id, string $email, string $role = 'recruiter'): string
    {
        return $this->actingAs($owner)->postJson(self::URL."/{$id}/invitations", ['email' => $email, 'role' => $role])->assertCreated()->json('data.id');
    }

    private function join(string $id, string $role = 'recruiter'): User
    {
        $user = $this->employer();
        OrganisationMember::create(['organisation_id' => $id, 'user_id' => $user->id, 'role' => $role, 'joined_at' => now()]);

        return $user;
    }

    /** D-218: members who joined in the same second keep a fixed order (joined, then id), so lists never shuffle. */
    public function test_members_who_joined_together_keep_a_fixed_order(): void
    {
        $owner = $this->employer();
        $id = $this->create($owner);
        $this->join($id);
        $this->join($id);
        OrganisationMember::where('organisation_id', $id)->update(['joined_at' => now()->startOfSecond()]);
        $expected = OrganisationMember::where('organisation_id', $id)->pluck('id')->sort()->values()->all();

        for ($i = 0; $i < 3; $i++) {
            $this->assertSame($expected, array_column($this->actingAs($owner)->getJson(self::URL."/{$id}/members")->assertOk()->json('data'), 'id'));
        }
    }

    public function test_owners_invite_by_email_and_the_invitee_is_told(): void
    {
        Notification::fake();
        $owner = $this->employer();
        $id = $this->create($owner);
        $invitee = $this->employer();

        $invitationId = $this->invite($owner, $id, strtoupper($invitee->email));
        $this->assertSame(mb_strtolower($invitee->email), OrganisationInvitation::findOrFail($invitationId)->email);
        Notification::assertSentTo(new AnonymousNotifiable, OrganisationInvitationNotification::class,
            fn ($n, $channels, $notifiable) => $notifiable->routes['mail'] === mb_strtolower($invitee->email) && $n->organisationName === 'Copperbelt Solar Ltd');

        $this->actingAs($owner)->postJson(self::URL."/{$id}/invitations", ['email' => $invitee->email, 'role' => 'recruiter'])
            ->assertUnprocessable()->assertJsonPath('errors.email.0', 'An invitation to this address is already waiting.');
        $this->actingAs($owner)->postJson(self::URL."/{$id}/invitations", ['email' => $owner->email, 'role' => 'owner'])
            ->assertUnprocessable()->assertJsonPath('errors.email.0', 'This person is already a member of the organisation.');
        $this->actingAs($owner)->postJson(self::URL."/{$id}/invitations", ['email' => 'not-an-email', 'role' => 'boss'])
            ->assertUnprocessable()->assertJsonValidationErrors(['email', 'role']);

        $recruiter = $this->join($id);
        $this->actingAs($recruiter)->postJson(self::URL."/{$id}/invitations", ['email' => 'x@example.org', 'role' => 'recruiter'])->assertForbidden();
        $members = $this->actingAs($owner)->getJson(self::URL."/{$id}/members")->assertOk()->json();
        $this->assertSame([$invitationId], array_column($members['invitations'], 'id'));
        $this->assertSame([], $this->actingAs($recruiter)->getJson(self::URL."/{$id}/members")->json('invitations'), 'Only owners see invitations');
        $this->assertSame([true, false], array_column($this->actingAs($owner)->getJson(self::URL."/{$id}/members")->json('data'), 'is_me'));

        $audit = AuditLog::where('action', 'organisation.member_invited')->sole();
        $this->assertStringNotContainsString($invitee->email, json_encode($audit->metadata), 'The audit entry does not copy the address');
    }

    public function test_the_invited_person_accepts_with_the_employer_role_or_declines(): void
    {
        Notification::fake();
        $owner = $this->employer();
        $id = $this->create($owner);
        $youth = $this->youth();
        $invitationId = $this->invite($owner, $id, $youth->email);

        $listed = $this->actingAs($youth)->getJson('/api/v1/me/organisation-invitations')->assertOk()->json();
        $this->assertSame([['id' => $invitationId, 'organisation' => ['id' => $id, 'name' => 'Copperbelt Solar Ltd'], 'role' => 'recruiter']],
            array_map(fn ($i) => array_diff_key($i, ['invited_by' => 1, 'expires_at' => 1]), $listed['data']));
        $this->assertFalse($listed['can_accept']);
        $this->actingAs($youth)->postJson("/api/v1/me/organisation-invitations/{$invitationId}/accept")->assertForbidden()
            ->assertJsonPath('message', 'You need the Employer role to join an organisation. Apply for it in your account settings first.');

        $stranger = $this->employer();
        $this->actingAs($stranger)->postJson("/api/v1/me/organisation-invitations/{$invitationId}/accept")->assertNotFound();
        $this->actingAs($stranger)->postJson("/api/v1/me/organisation-invitations/{$invitationId}/decline")->assertNotFound();

        $youth->roles()->attach(Role::where('slug', 'employer')->value('id'));
        $this->actingAs($youth->fresh())->postJson("/api/v1/me/organisation-invitations/{$invitationId}/accept")->assertCreated()->assertJsonPath('data.role', 'recruiter');
        $this->assertTrue(OrganisationMember::where('organisation_id', $id)->where('user_id', $youth->id)->exists());
        $this->actingAs($youth->fresh())->postJson("/api/v1/me/organisation-invitations/{$invitationId}/accept")->assertNotFound();
        $this->assertSame(1, AuditLog::where('action', 'organisation.member_joined')->count());

        $other = $this->employer();
        $declined = $this->invite($owner, $id, $other->email);
        $this->actingAs($other)->postJson("/api/v1/me/organisation-invitations/{$declined}/decline")->assertNoContent();
        $this->actingAs($other)->postJson("/api/v1/me/organisation-invitations/{$declined}/accept")->assertNotFound();
        $this->assertSame([], $this->actingAs($other)->getJson('/api/v1/me/organisation-invitations')->json('data'));
    }

    public function test_expired_and_revoked_invitations_cannot_be_accepted_and_can_be_sent_again(): void
    {
        Notification::fake();
        $owner = $this->employer();
        $id = $this->create($owner);
        $invitee = $this->employer();
        $revoked = $this->invite($owner, $id, $invitee->email);
        $this->actingAs($this->join($id))->deleteJson(self::URL."/{$id}/invitations/{$revoked}")->assertForbidden();
        $this->actingAs($owner)->deleteJson(self::URL."/{$id}/invitations/{$revoked}")->assertNoContent();
        $this->actingAs($invitee)->postJson("/api/v1/me/organisation-invitations/{$revoked}/accept")->assertNotFound();

        $expired = $this->invite($owner, $id, $invitee->email);
        $this->travel(15)->days();
        $this->actingAs($invitee)->postJson("/api/v1/me/organisation-invitations/{$expired}/accept")->assertNotFound();
        $this->invite($owner, $id, $invitee->email); // the expired one is closed automatically
    }

    public function test_an_organisation_has_at_most_25_members_including_open_invitations(): void
    {
        Notification::fake();
        $owner = $this->employer();
        $id = $this->create($owner);
        for ($i = 1; $i <= 24; $i++) {
            OrganisationInvitation::create(['organisation_id' => $id, 'email' => "person{$i}@example.org", 'role' => 'recruiter', 'invited_by' => $owner->id, 'expires_at' => now()->addDay()]);
        }
        $this->actingAs($owner)->postJson(self::URL."/{$id}/invitations", ['email' => 'one-more@example.org', 'role' => 'recruiter'])
            ->assertUnprocessable()->assertJsonPath('errors.limit.0', 'An organisation can have at most 25 members, including open invitations.');
    }

    public function test_joining_respects_the_three_organisation_limit(): void
    {
        Notification::fake();
        $person = $this->employer();
        foreach (['One Ltd', 'Two Ltd', 'Three Ltd'] as $name) {
            $this->create($person, ['name' => $name]);
        }
        $owner = $this->employer();
        $id = $this->create($owner, ['name' => 'Four Ltd']);
        $invitation = $this->invite($owner, $id, $person->email);
        $this->actingAs($person)->postJson("/api/v1/me/organisation-invitations/{$invitation}/accept")->assertUnprocessable()
            ->assertJsonPath('errors.limit.0', 'You can belong to at most 3 organisations.');
    }

    public function test_owners_manage_roles_and_members_and_the_last_owner_cannot_go(): void
    {
        $owner = $this->employer();
        $id = $this->create($owner);
        $ownerMember = OrganisationMember::where('user_id', $owner->id)->value('id');
        $recruiter = $this->join($id);
        $recruiterMember = OrganisationMember::where('user_id', $recruiter->id)->value('id');

        $this->actingAs($owner)->patchJson(self::URL."/{$id}/members/{$ownerMember}", ['role' => 'recruiter'])->assertUnprocessable()
            ->assertJsonPath('errors.member.0', 'An organisation must keep at least one owner. Make someone else an owner first.');
        $this->actingAs($owner)->deleteJson(self::URL."/{$id}/members/{$ownerMember}")->assertUnprocessable(); // the last owner cannot leave
        $this->actingAs($recruiter)->patchJson(self::URL."/{$id}/members/{$recruiterMember}", ['role' => 'owner'])->assertForbidden();
        $this->actingAs($recruiter)->deleteJson(self::URL."/{$id}/members/{$ownerMember}")->assertForbidden();

        $this->actingAs($owner)->patchJson(self::URL."/{$id}/members/{$recruiterMember}", ['role' => 'owner'])->assertOk()->assertJsonPath('data.role', 'owner');
        $this->actingAs($owner)->deleteJson(self::URL."/{$id}/members/{$ownerMember}")->assertNoContent(); // now the first owner can leave
        $this->assertSame([$recruiter->id], OrganisationMember::where('organisation_id', $id)->pluck('user_id')->all());
        $this->actingAs($owner)->getJson(self::URL."/{$id}")->assertNotFound();

        $third = $this->join($id);
        $thirdMember = OrganisationMember::where('user_id', $third->id)->value('id');
        $this->actingAs($third)->deleteJson(self::URL."/{$id}/members/{$thirdMember}")->assertNoContent(); // a recruiter leaves

        $this->assertSame(1, AuditLog::where('action', 'organisation.member_role_changed')->count());
        $this->assertSame(2, AuditLog::where('action', 'organisation.member_left')->count());
    }

    public function test_account_deletion_hands_ownership_on_or_deletes_an_organisation_with_nobody_left(): void
    {
        $solo = $this->employer();
        $alone = $this->create($solo, ['name' => 'Alone Ltd']);

        $founder = $this->employer();
        $shared = $this->create($founder, ['name' => 'Shared Ltd']);
        $this->travel(1)->minutes();
        $first = $this->join($shared);
        $this->travel(1)->minutes();
        $this->join($shared);

        app(AccountDeletionService::class)->delete($solo);
        app(AccountDeletionService::class)->delete($founder);

        $this->assertNull(Organisation::find($alone));
        $this->assertSame([$first->id], OrganisationMember::where('organisation_id', $shared)->where('role', 'owner')->pluck('user_id')->all());
        $this->assertSame(1, AuditLog::where('action', 'organisation.ownership_transferred')->count());
        $this->assertSame(1, AuditLog::where('action', 'identity.account_deleted')->where('metadata->user_id', $solo->id)->sole()->metadata['organisations_deleted']);
    }
}
