<?php

namespace Tests\Feature\Identity;

use App\Models\User;
use App\Modules\Audit\Models\AuditLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\PendingCommand;
use Tests\TestCase;

class CreateSuperAdminCommandTest extends TestCase
{
    use RefreshDatabase;

    private function runCommand(string $email, string $password, string $confirm): PendingCommand
    {
        return $this->artisan('ytp:create-super-admin')
            ->expectsQuestion('First name', 'Ada')
            ->expectsQuestion('Last name', 'Admin')
            ->expectsQuestion('Email address', $email)
            ->expectsQuestion('Password (min. 12 characters)', $password)
            ->expectsQuestion('Confirm password', $confirm);
    }

    public function test_creates_a_verified_super_admin_and_audits_it(): void
    {
        $this->runCommand('Ada@Example.org', 'a-long-local-passphrase', 'a-long-local-passphrase')->assertSuccessful();

        $user = User::where('email', 'ada@example.org')->firstOrFail();
        $this->assertTrue($user->hasRole('super_admin'));
        $this->assertNotNull($user->email_verified_at);
        $this->assertTrue(AuditLog::where('action', 'admin.super_admin_created')->where('subject_id', $user->id)->exists());
    }

    public function test_rejects_short_or_mismatched_passwords_and_duplicate_emails(): void
    {
        $this->runCommand('a@example.org', 'short', 'short')->assertFailed();
        $this->runCommand('a@example.org', 'a-long-local-passphrase', 'different-passphrase')->assertFailed();

        User::factory()->create(['email' => 'taken@example.org']);
        $this->runCommand('TAKEN@example.org', 'a-long-local-passphrase', 'a-long-local-passphrase')->assertFailed();

        $this->assertSame(1, User::count());
    }
}
