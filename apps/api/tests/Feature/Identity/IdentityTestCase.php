<?php

namespace Tests\Feature\Identity;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Base for identity API tests. Requests carry the web app's Referer so Sanctum
 * treats them as first-party SPA requests (session + cookies), exactly like
 * the browser.
 */
abstract class IdentityTestCase extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withHeaders([
            'Accept' => 'application/json',
            'Referer' => 'http://localhost:3000/',
        ]);
    }

    /** @param  array<string, mixed>  $overrides */
    protected function registrationData(array $overrides = []): array
    {
        return array_merge([
            'first_name' => 'Chanda',
            'last_name' => 'Mwale',
            'email' => 'chanda@example.org',
            'password' => 'correct horse battery',
            'password_confirmation' => 'correct horse battery',
            'account_types' => ['youth'],
        ], $overrides);
    }

    /**
     * The test app is reused between requests, so guards keep the user they
     * resolved earlier. A real HTTP request always starts fresh; mimic that.
     */
    protected function freshRequestGuards(): void
    {
        $this->app['auth']->forgetGuards();
    }

    /** Act as a different user with a clean session, as a separate browser would. */
    protected function actingAsFresh(User $user): static
    {
        $this->freshRequestGuards();
        $this->flushSession();

        return $this->actingAs($user->fresh());
    }

    /** Rate limits live in the cache; reset them between deliberate repeat attempts. */
    protected function resetRateLimits(): void
    {
        $this->app['cache']->store()->flush();
    }

    protected function user(string ...$roles): User
    {
        return User::factory()->withRoles(...$roles)->create();
    }
}
