<?php

namespace Tests\Feature\Talent;

use App\Models\User;

/** Who may use the talent profile and privacy endpoints (Stage 2 criterion 7). */
class TalentAccessTest extends TalentTestCase
{
    /** @var list<array{string, string}> */
    private const ROUTES = [
        ['GET', '/api/v1/me/talent-profile'],
        ['PUT', '/api/v1/me/talent-profile'],
        ['GET', '/api/v1/me/talent/completeness'],
        ['GET', '/api/v1/me/privacy'],
        ['PUT', '/api/v1/me/privacy'],
        ['GET', '/api/v1/me/consents'],
    ];

    public function test_guests_get_401(): void
    {
        foreach (self::ROUTES as [$method, $uri]) {
            $this->json($method, $uri)->assertUnauthorized();
        }
    }

    public function test_non_youth_roles_get_403(): void
    {
        foreach (['employer', 'client', 'mentor', 'training_partner', 'iaz_staff', 'iaz_admin', 'super_admin'] as $role) {
            $this->actingAsFresh($this->user($role));
            foreach (self::ROUTES as [$method, $uri]) {
                $this->json($method, $uri, ['category' => 'student', 'availability' => 'immediately'])->assertForbidden();
            }
        }
    }

    public function test_unverified_youth_get_403(): void
    {
        $this->actingAs(User::factory()->unverified()->withRoles('youth')->create());
        foreach (self::ROUTES as [$method, $uri]) {
            $this->json($method, $uri)->assertForbidden();
        }
    }

    public function test_suspended_youth_are_signed_out(): void
    {
        $this->actingAs(User::factory()->suspended()->withRoles('youth')->create())
            ->getJson('/api/v1/me/talent-profile')->assertForbidden()->assertJsonPath('code', 'account_suspended');
    }

    public function test_a_youth_with_other_roles_keeps_access_and_workspaces(): void
    {
        $this->saveProfile($this->user('youth', 'client'))->assertCreated();
        $this->getJson('/api/v1/me')->assertJsonPath('user.workspaces.*.slug', ['talent', 'client']);
    }
}
