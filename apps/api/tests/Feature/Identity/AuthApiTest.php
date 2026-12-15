<?php

namespace Tests\Feature\Identity;

use App\Models\User;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Identity\Notifications\VerifyEmailNotification;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;

class AuthApiTest extends IdentityTestCase
{
    // ---- Registration ----------------------------------------------------

    public function test_registration_creates_an_account_with_the_chosen_roles_and_signs_in(): void
    {
        Notification::fake();

        $this->postJson('/api/v1/auth/register', $this->registrationData([
            'email' => '  Chanda@Example.ORG ',
            'account_types' => ['client', 'youth'],
        ]))
            ->assertCreated()
            ->assertJsonPath('user.email', 'chanda@example.org')
            ->assertJsonPath('user.email_verified', false)
            ->assertJsonPath('user.workspaces.0.slug', 'talent')
            ->assertJsonPath('user.workspaces.1.slug', 'client')
            ->assertJsonPath('user.active_workspace', 'talent')
            ->assertJsonMissingPath('user.password');

        $user = User::where('email', 'chanda@example.org')->firstOrFail();
        $this->assertTrue(Hash::check('correct horse battery', $user->password));
        $this->assertStringStartsWith('$argon2id$', $user->password);
        Notification::assertSentTo($user, VerifyEmailNotification::class);
        $this->assertAuthenticatedAs($user, 'web');
        $this->assertTrue(AuditLog::where('action', 'auth.registered')->where('actor_id', $user->id)->exists());
    }

    public function test_registration_cannot_grant_approval_or_staff_roles(): void
    {
        // Employer, Mentor and Training Partner must be requested (D-030); staff roles never.
        foreach (['employer', 'mentor', 'training_partner', 'iaz_staff', 'iaz_admin', 'super_admin', 'nonexistent'] as $role) {
            $this->resetRateLimits();
            $this->postJson('/api/v1/auth/register', $this->registrationData(['account_types' => ['youth', $role]]))
                ->assertUnprocessable()
                ->assertJsonValidationErrors('account_types.1');
        }

        $this->assertSame(0, User::count());
    }

    public function test_registration_validates_input(): void
    {
        $this->postJson('/api/v1/auth/register', $this->registrationData([
            'first_name' => '',
            'email' => 'not-an-email',
            'password' => 'short',
            'password_confirmation' => 'short',
            'account_types' => [],
        ]))->assertUnprocessable()
            ->assertJsonValidationErrors(['first_name', 'email', 'password', 'account_types']);

        $this->postJson('/api/v1/auth/register', $this->registrationData([
            'password_confirmation' => 'something else entirely',
        ]))->assertJsonValidationErrors('password');
    }

    public function test_registration_rejects_an_email_already_in_use_whatever_its_case(): void
    {
        User::factory()->create(['email' => 'chanda@example.org']);

        $this->postJson('/api/v1/auth/register', $this->registrationData(['email' => 'CHANDA@example.org']))
            ->assertJsonValidationErrors('email');
    }

    // ---- Login / logout --------------------------------------------------

    public function test_login_starts_a_new_session_and_records_the_login(): void
    {
        $user = $this->user('youth');
        $this->withSession(['probe' => 'before-login']);
        $before = session()->getId();

        $this->postJson('/api/v1/auth/login', ['email' => strtoupper($user->email), 'password' => 'password'])
            ->assertOk()
            ->assertJsonPath('user.id', $user->id)
            ->assertJsonPath('user.permissions', ['talent.profile.manage', 'workspace.talent.access']);

        $this->assertAuthenticatedAs($user, 'web');
        $this->assertNotSame($before, session()->getId(), 'Session id must be regenerated on login');
        $this->assertNotNull($user->fresh()->last_login_at);
        $this->assertTrue(AuditLog::where('action', 'auth.login')->where('actor_id', $user->id)->exists());
    }

    public function test_wrong_password_and_unknown_email_get_the_same_generic_error(): void
    {
        $user = $this->user('youth');
        $message = 'These credentials do not match our records.';

        $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'wrong'])
            ->assertUnprocessable()->assertJsonPath('errors.email.0', $message);
        $this->postJson('/api/v1/auth/login', ['email' => 'nobody@example.org', 'password' => 'wrong'])
            ->assertUnprocessable()->assertJsonPath('errors.email.0', $message);

        $this->assertGuest('web');
        $this->assertSame(2, AuditLog::where('action', 'auth.login_failed')->count());
    }

    public function test_suspended_accounts_cannot_log_in(): void
    {
        $user = User::factory()->suspended()->withRoles('youth')->create();

        $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'password'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.email.0', 'This account is suspended. Contact the YTP team for help.');

        $this->assertGuest('web');
        $this->assertTrue(AuditLog::where('action', 'auth.login_blocked')->exists());
    }

    public function test_logout_ends_the_session(): void
    {
        $user = $this->user('youth');
        $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'password'])->assertOk();

        $this->postJson('/api/v1/auth/logout')->assertNoContent();

        $this->assertGuest('web');
        $this->freshRequestGuards();
        $this->getJson('/api/v1/me')->assertUnauthorized();
        $this->assertTrue(AuditLog::where('action', 'auth.logout')->where('actor_id', $user->id)->exists());
    }

    public function test_login_is_rate_limited(): void
    {
        $user = $this->user('youth');

        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'wrong'])->assertUnprocessable();
        }

        $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'password'])
            ->assertTooManyRequests();
        $this->assertGuest('web');
    }

    public function test_successful_logins_do_not_count_towards_the_lockout(): void
    {
        $user = $this->user('youth');

        for ($i = 0; $i < 8; $i++) {
            $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'password'])->assertOk();
            $this->postJson('/api/v1/auth/logout')->assertNoContent();
            $this->freshRequestGuards();
        }

        // A success also clears earlier failures.
        for ($i = 0; $i < 4; $i++) {
            $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'wrong']);
        }
        $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'password'])->assertOk();
        $this->postJson('/api/v1/auth/logout');
        $this->freshRequestGuards();
        for ($i = 0; $i < 4; $i++) {
            $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'wrong'])->assertUnprocessable();
        }
        $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'password'])->assertOk();
    }

    public function test_lockout_is_audited_and_tells_the_user_when_to_retry(): void
    {
        $user = $this->user('youth');
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'wrong']);
        }

        $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'password'])
            ->assertTooManyRequests()
            ->assertHeader('Retry-After');
        $this->assertTrue(AuditLog::where('action', 'auth.login_throttled')->exists());
    }

    // ---- Current user and workspaces --------------------------------------

    public function test_me_requires_authentication(): void
    {
        $this->getJson('/api/v1/me')->assertUnauthorized()->assertJsonPath('message', 'Unauthenticated.');
    }

    public function test_me_describes_roles_permissions_and_workspaces(): void
    {
        $user = $this->user('youth', 'iaz_staff');

        $this->actingAs($user)->getJson('/api/v1/me')
            ->assertOk()
            ->assertJsonPath('user.roles.0.slug', 'iaz_staff') // highest rank first
            ->assertJsonPath('user.workspaces', [
                ['slug' => 'talent', 'name' => 'Talent'],
                ['slug' => 'admin', 'name' => 'YTP Administration'],
            ])
            ->assertJsonPath('user.permissions', ['audit.view', 'learning.monitor', 'mentorship.monitor', 'organisations.verify', 'role_requests.review', 'talent.profile.manage', 'users.view', 'workspace.admin.access', 'workspace.talent.access']);
    }

    public function test_users_can_switch_only_to_their_own_workspaces(): void
    {
        $user = $this->user('youth', 'client');

        $this->actingAs($user)->putJson('/api/v1/me/workspace', ['workspace' => 'client'])
            ->assertOk()->assertJsonPath('user.active_workspace', 'client');

        $this->putJson('/api/v1/me/workspace', ['workspace' => 'admin'])
            ->assertUnprocessable()->assertJsonValidationErrors('workspace');

        $this->assertSame('client', $user->fresh()->active_workspace);
    }

    public function test_unverified_users_cannot_switch_workspaces(): void
    {
        $user = User::factory()->unverified()->withRoles('youth', 'client')->create();

        $this->actingAs($user)->putJson('/api/v1/me/workspace', ['workspace' => 'client'])
            ->assertForbidden()
            ->assertJsonPath('message', 'Your email address is not verified.');
    }

    public function test_a_suspended_user_is_signed_out_on_their_next_request(): void
    {
        $user = $this->user('youth');
        $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'password'])->assertOk();

        $user->forceFill(['status' => User::STATUS_SUSPENDED, 'suspended_at' => now()])->save();
        $this->freshRequestGuards();

        $this->getJson('/api/v1/me')->assertForbidden()->assertJsonPath('code', 'account_suspended');
        $this->assertGuest('web');
    }
}
