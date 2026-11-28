<?php

namespace Tests\Feature\Identity;

use App\Models\User;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Identity\Notifications\VerifyEmailNotification;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;

class AccountApiTest extends IdentityTestCase
{
    public function test_account_endpoints_require_authentication(): void
    {
        $this->patchJson('/api/v1/me/profile', ['first_name' => 'X', 'last_name' => 'Y'])->assertUnauthorized();
        $this->putJson('/api/v1/me/email', [])->assertUnauthorized();
        $this->putJson('/api/v1/me/password', [])->assertUnauthorized();
    }

    public function test_profile_name_can_be_updated_and_only_changes_are_audited(): void
    {
        $user = User::factory()->withRoles('youth')->create(['first_name' => 'Old', 'last_name' => 'Name']);

        $this->actingAs($user)->patchJson('/api/v1/me/profile', ['first_name' => ' New ', 'last_name' => 'Name'])
            ->assertOk()->assertJsonPath('user.first_name', 'New');

        $log = AuditLog::where('action', 'account.profile_updated')->sole();
        $this->assertSame(['first_name' => 'Old'], $log->before);
        $this->assertSame(['first_name' => 'New'], $log->after);

        // No change, no entry.
        $this->patchJson('/api/v1/me/profile', ['first_name' => 'New', 'last_name' => 'Name'])->assertOk();
        $this->assertSame(1, AuditLog::where('action', 'account.profile_updated')->count());
    }

    public function test_changing_email_needs_the_current_password_and_requires_reverification(): void
    {
        Notification::fake();
        $user = $this->user('youth');
        User::factory()->create(['email' => 'taken@example.org']);

        $this->actingAs($user)->putJson('/api/v1/me/email', ['email' => 'new@example.org', 'current_password' => 'wrong'])
            ->assertJsonValidationErrors('current_password');
        $this->putJson('/api/v1/me/email', ['email' => 'TAKEN@example.org', 'current_password' => 'password'])
            ->assertJsonValidationErrors('email');

        $this->putJson('/api/v1/me/email', ['email' => 'New@Example.org', 'current_password' => 'password'])
            ->assertOk()
            ->assertJsonPath('user.email', 'new@example.org')
            ->assertJsonPath('user.email_verified', false);

        Notification::assertSentTo($user, VerifyEmailNotification::class);
        $log = AuditLog::where('action', 'account.email_changed')->sole();
        $this->assertSame(['email' => 'new@example.org'], $log->after);
    }

    public function test_changing_password_needs_the_current_password(): void
    {
        $user = $this->user('youth');

        $this->actingAs($user)->putJson('/api/v1/me/password', [
            'current_password' => 'wrong',
            'password' => 'a brand new passphrase',
            'password_confirmation' => 'a brand new passphrase',
        ])->assertJsonValidationErrors('current_password');

        $this->putJson('/api/v1/me/password', [
            'current_password' => 'password',
            'password' => 'short',
            'password_confirmation' => 'short',
        ])->assertJsonValidationErrors('password');

        $oldRemember = $user->fresh()->remember_token;
        $this->putJson('/api/v1/me/password', [
            'current_password' => 'password',
            'password' => 'a brand new passphrase',
            'password_confirmation' => 'a brand new passphrase',
        ])->assertOk();

        $fresh = $user->fresh();
        $this->assertTrue(Hash::check('a brand new passphrase', $fresh->password));
        $this->assertNotSame($oldRemember, $fresh->remember_token, 'Remember-me cookies elsewhere must stop working');
        $this->assertTrue(AuditLog::where('action', 'account.password_changed')->where('actor_id', $user->id)->exists());
        $this->assertFalse(
            AuditLog::where('action', 'account.password_changed')->get()
                ->contains(fn ($l) => str_contains(json_encode($l->toArray()), 'passphrase')),
            'Passwords must never be written to the audit log',
        );
    }

    public function test_a_password_change_signs_out_other_sessions_but_keeps_this_one(): void
    {
        $user = $this->user('youth');

        // Session A signs in, then (simulating another device) the password
        // changes underneath it.
        $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'password'])->assertOk();
        $this->getJson('/api/v1/me')->assertOk(); // stores the password hash in session A

        $user->forceFill(['password' => 'changed on another device'])->save();
        $this->freshRequestGuards();

        $this->getJson('/api/v1/me')->assertUnauthorized();
    }
}
