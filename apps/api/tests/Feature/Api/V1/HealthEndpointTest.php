<?php

namespace Tests\Feature\Api\V1;

use App\Services\Health\HealthChecker;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Tests\TestCase;

/**
 * Behaviour of GET /api/v1/health with controlled (fake) dependency checks.
 */
class HealthEndpointTest extends TestCase
{
    /**
     * @param  array<string, \Closure(): void>  $checks
     * @param  array<string, \Closure(): void>  $informational
     */
    private function fakeChecks(array $checks, array $informational = []): void
    {
        $this->app->instance(HealthChecker::class, new HealthChecker(
            $this->app['db'], $this->app['redis'], $this->app['filesystem'], $checks, $informational,
        ));
    }

    public function test_an_unavailable_scanner_is_reported_but_does_not_change_liveness(): void
    {
        Log::spy();
        $this->fakeChecks(
            ['database' => fn () => null],
            ['scanner' => fn () => throw new RuntimeException('clamav:3310 refused')],
        );

        $response = $this->getJson('/api/v1/health')
            ->assertOk()
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('checks.database.status', 'ok')
            ->assertJsonPath('informational.scanner.status', 'unavailable')
            ->assertJsonMissingPath('checks.scanner');

        $this->assertStringNotContainsString('clamav:3310', $response->getContent());
        Log::shouldHaveReceived('warning')->once();
    }

    public function test_a_failed_required_check_is_503_whatever_the_scanner_reports(): void
    {
        Log::spy();
        $this->fakeChecks(
            ['database' => fn () => throw new RuntimeException('down')],
            ['scanner' => fn () => null],
        );

        $this->getJson('/api/v1/health')
            ->assertStatus(503)
            ->assertJsonPath('status', 'degraded')
            ->assertJsonPath('informational.scanner.status', 'ok');
    }

    public function test_an_available_scanner_is_reported_ok(): void
    {
        $this->fakeChecks(['database' => fn () => null], ['scanner' => fn () => null]);

        $this->getJson('/api/v1/health')->assertOk()->assertJsonPath('informational.scanner.status', 'ok');
    }

    public function test_reports_ok_when_all_checks_pass(): void
    {
        $this->fakeChecks(['database' => fn () => null, 'redis' => fn () => null]);

        $this->getJson('/api/v1/health')
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('service', 'ytp-api')
            ->assertJsonPath('checks.app.status', 'ok')
            ->assertJsonPath('checks.database.status', 'ok')
            ->assertJsonStructure([
                'status', 'service', 'version', 'timestamp',
                'checks' => ['database' => ['status', 'latency_ms']],
            ]);
    }

    public function test_reports_degraded_with_503_when_a_check_fails(): void
    {
        Log::spy();
        $this->fakeChecks([
            'database' => fn () => null,
            'redis' => fn () => throw new RuntimeException('secret-host:6379 refused'),
        ]);

        $response = $this->getJson('/api/v1/health')
            ->assertStatus(503)
            ->assertJsonPath('status', 'degraded')
            ->assertJsonPath('checks.database.status', 'ok')
            ->assertJsonPath('checks.redis.status', 'fail');

        // Failure details are logged, never exposed to the public.
        $this->assertStringNotContainsString('secret-host', $response->getContent());
        Log::shouldHaveReceived('warning')->once();
    }

    public function test_health_is_only_served_under_v1(): void
    {
        $this->getJson('/api/health')->assertNotFound();
    }

    public function test_unknown_api_routes_return_json_errors(): void
    {
        $this->get('/api/v1/does-not-exist')
            ->assertNotFound()
            ->assertHeader('Content-Type', 'application/json')
            ->assertJsonStructure(['message']);
    }
}
