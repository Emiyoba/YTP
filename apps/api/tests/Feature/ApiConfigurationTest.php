<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * Cross-cutting API configuration: root response, CORS and Sanctum readiness.
 */
class ApiConfigurationTest extends TestCase
{
    public function test_root_returns_json_pointing_at_the_api(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertJsonPath('health', url('/api/v1/health'));
    }

    public function test_cors_allows_the_web_app_origin_with_credentials(): void
    {
        $this->withHeaders([
            'Origin' => 'http://localhost:3000',
            'Access-Control-Request-Method' => 'GET',
        ])->options('/api/v1/health')
            ->assertNoContent()
            ->assertHeader('Access-Control-Allow-Origin', 'http://localhost:3000')
            ->assertHeader('Access-Control-Allow-Credentials', 'true');
    }

    public function test_cors_does_not_allow_other_origins(): void
    {
        $response = $this->withHeaders([
            'Origin' => 'https://evil.example',
            'Access-Control-Request-Method' => 'GET',
        ])->options('/api/v1/health');

        $this->assertNotSame('https://evil.example', $response->headers->get('Access-Control-Allow-Origin'));
        $this->assertNotSame('*', $response->headers->get('Access-Control-Allow-Origin'));
    }

    public function test_sanctum_csrf_cookie_route_is_available_for_the_spa(): void
    {
        $this->get('/sanctum/csrf-cookie')
            ->assertNoContent()
            ->assertCookie('XSRF-TOKEN');
    }

    public function test_web_app_is_a_sanctum_stateful_domain(): void
    {
        $this->assertContains('localhost:3000', config('sanctum.stateful'));
    }

    public function test_authentication_endpoints_live_only_under_api_v1_auth(): void
    {
        // Laravel's scaffold /api/user route was removed; auth is under /auth (M1).
        $this->getJson('/api/v1/user')->assertNotFound();
        $this->postJson('/api/v1/login')->assertNotFound();
        $this->postJson('/api/login')->assertNotFound();
    }
}
