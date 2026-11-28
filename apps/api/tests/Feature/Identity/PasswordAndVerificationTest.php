<?php

namespace Tests\Feature\Identity;

use App\Models\User;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Identity\Notifications\ResetPasswordNotification;
use App\Modules\Identity\Notifications\VerifyEmailNotification;
use Illuminate\Support\Facades\Notification;

class PasswordAndVerificationTest extends IdentityTestCase
{
    // ---- Password reset -------------------------------------------------

    public function test_forgot_password_answers_identically_for_known_and_unknown_emails(): void
    {
        Notification::fake();
        $user = $this->user('youth');

        $known = $this->postJson('/api/v1/auth/forgot-password', ['email' => strtoupper($user->email)])->assertOk();
        $unknown = $this->postJson('/api/v1/auth/forgot-password', ['email' => 'nobody@example.org'])->assertOk();

        $this->assertSame($known->json(), $unknown->json());
        Notification::assertSentTo($user, ResetPasswordNotification::class);
        Notification::assertCount(1);
    }

    public function test_reset_link_points_at_the_web_app(): void
    {
        Notification::fake();
        $user = $this->user('youth');

        $this->postJson('/api/v1/auth/forgot-password', ['email' => $user->email]);

        Notification::assertSentTo($user, ResetPasswordNotification::class, function ($n) use ($user) {
            $url = $n->toMail($user)->actionUrl;

            return str_starts_with($url, 'http://localhost:3000/reset-password?token=')
                && str_contains($url, 'email='.urlencode($user->email));
        });
    }

    public function test_password_can_be_reset_with_the_emailed_token(): void
    {
        Notification::fake();
        $user = User::factory()->unverified()->withRoles('youth')->create();
        $this->postJson('/api/v1/auth/forgot-password', ['email' => $user->email]);

        $token = null;
        Notification::assertSentTo($user, ResetPasswordNotification::class, function ($n) use (&$token) {
            $token = $n->token;

            return true;
        });

        $this->postJson('/api/v1/auth/reset-password', [
            'token' => $token,
            'email' => $user->email,
            'password' => 'a brand new passphrase',
            'password_confirmation' => 'a brand new passphrase',
        ])->assertOk();

        $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'password'])->assertUnprocessable();
        $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'a brand new passphrase'])->assertOk();
        $this->assertNotNull($user->fresh()->email_verified_at, 'Following the emailed link proves the inbox');
        $this->assertTrue(AuditLog::where('action', 'auth.password_reset')->where('actor_id', $user->id)->exists());

        // A token works once.
        $this->postJson('/api/v1/auth/logout');
        $this->postJson('/api/v1/auth/reset-password', [
            'token' => $token, 'email' => $user->email,
            'password' => 'another new passphrase', 'password_confirmation' => 'another new passphrase',
        ])->assertUnprocessable();
    }

    public function test_reset_rejects_invalid_tokens(): void
    {
        $user = $this->user('youth');

        $this->postJson('/api/v1/auth/reset-password', [
            'token' => 'forged-token',
            'email' => $user->email,
            'password' => 'a brand new passphrase',
            'password_confirmation' => 'a brand new passphrase',
        ])->assertUnprocessable()->assertJsonValidationErrors('email');
    }

    // ---- Email verification ---------------------------------------------

    /** @return array{id: string, hash: string, expires: string, signature: string} */
    private function verificationParams(User $user): array
    {
        Notification::fake();
        $user->sendEmailVerificationNotification();

        $url = null;
        Notification::assertSentTo($user, VerifyEmailNotification::class, function ($n) use ($user, &$url) {
            $url = $n->toMail($user)->actionUrl;

            return true;
        });

        $this->assertStringStartsWith('http://localhost:3000/verify-email/confirm?', $url);
        parse_str((string) parse_url($url, PHP_URL_QUERY), $params);

        return $params;
    }

    public function test_the_emailed_link_verifies_the_address_even_when_signed_out(): void
    {
        $user = User::factory()->unverified()->withRoles('youth')->create();

        $this->postJson('/api/v1/auth/email/verify', $this->verificationParams($user))
            ->assertOk()->assertJsonPath('verified', true);

        $this->assertTrue($user->fresh()->hasVerifiedEmail());
        $this->assertTrue(AuditLog::where('action', 'auth.email_verified')->where('subject_id', $user->id)->exists());
    }

    public function test_tampered_expired_or_mismatched_links_are_rejected(): void
    {
        $user = User::factory()->unverified()->withRoles('youth')->create();
        $other = User::factory()->unverified()->withRoles('youth')->create();
        $params = $this->verificationParams($user);

        $cases = [
            'other user' => ['id' => $other->id] + $params,
            'bad hash' => ['hash' => sha1('someone@else.org')] + $params,
            'bad signature' => ['signature' => str_repeat('a', 64)] + $params,
            'extended expiry' => ['expires' => (string) ((int) $params['expires'] + 3600)] + $params,
        ];

        foreach ($cases as $name => $payload) {
            $this->postJson('/api/v1/auth/email/verify', $payload)
                ->assertUnprocessable("Case: {$name}")
                ->assertJsonValidationErrors('link');
        }

        $this->travel(61)->minutes();
        $this->postJson('/api/v1/auth/email/verify', $params)->assertUnprocessable();

        $this->assertFalse($user->fresh()->hasVerifiedEmail());
        $this->assertFalse($other->fresh()->hasVerifiedEmail());
    }

    public function test_resend_requires_sign_in_and_only_sends_when_unverified(): void
    {
        Notification::fake();
        $this->postJson('/api/v1/auth/email/resend')->assertUnauthorized();

        $unverified = User::factory()->unverified()->withRoles('youth')->create();
        $this->actingAs($unverified)->postJson('/api/v1/auth/email/resend')->assertOk();
        Notification::assertSentTo($unverified, VerifyEmailNotification::class);

        $verified = $this->user('youth');
        $this->actingAs($verified)->postJson('/api/v1/auth/email/resend')->assertOk();
        Notification::assertNotSentTo($verified, VerifyEmailNotification::class);
    }
}
