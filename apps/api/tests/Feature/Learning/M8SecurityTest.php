<?php

namespace Tests\Feature\Learning;

use App\Models\User;
use App\Modules\Learning\Models\LearningCategory;
use App\Modules\Learning\Models\LearningProvider;
use App\Modules\Opportunities\Models\Organisation;
use App\Modules\Opportunities\Models\OrganisationMember;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Identity\IdentityTestCase;

/**
 * M8 route-table security (M8_1_DESIGN §9, D-214), read from the route table so every new learning route is
 * covered: signed out 401; people without the permission or outside the organisation 403 or 404; no reason
 * text or other organisation's details in refusals.
 */
class M8SecurityTest extends IdentityTestCase
{
    private const M8_URIS = '#^api/v1/(learning/|admin/learning/|employer/organisations/\{organisation\}/learning)#';

    private const SECRET = 'Internal note: documents did not match the register.';

    /** @var array<string, string> */
    private array $ids = [];

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $owner = $this->user('employer');
        $org = Organisation::create(['name' => 'Ndola Learning Hub', 'type' => 'ngo', 'contact_email' => 'hub@example.org']);
        DB::table('organisations')->where('id', $org->id)->update(['verification_status' => 'pending']);
        DB::table('organisations')->where('id', $org->id)->update(['verification_status' => 'verified', 'verified_at' => now(), 'verification_expires_at' => now()->addMonths(12)]);
        $member = OrganisationMember::create(['organisation_id' => $org->id, 'user_id' => $owner->id, 'role' => 'owner', 'joined_at' => now()]);
        $provider = LearningProvider::create(['organisation_id' => $org->id, 'public_name' => 'Ndola Learning Hub', 'status' => 'refused', 'reason' => self::SECRET]);
        $this->ids = ['organisation' => $org->id, 'member' => $member->id, 'provider' => $provider->id, 'category' => LearningCategory::value('id')];
    }

    /** @return Collection<int, RoutingRoute> */
    private function m8Routes(): Collection
    {
        return collect(Route::getRoutes()->getRoutes())->filter(fn (RoutingRoute $r) => preg_match(self::M8_URIS, $r->uri()) === 1)->values();
    }

    private function method(RoutingRoute $route): string
    {
        return collect($route->methods())->first(fn ($m) => $m !== 'HEAD');
    }

    private function path(RoutingRoute $route): string
    {
        return '/'.preg_replace_callback('/\{(\w+)\??\}/', fn ($m) => $this->ids[$m[1]], $route->uri());
    }

    private function hit(?User $user, RoutingRoute $route): TestResponse
    {
        $this->resetRateLimits();
        $this->freshRequestGuards();
        $this->flushSession();
        if ($user !== null) {
            $this->actingAsFresh($user);
        }

        return $this->json($this->method($route), $this->path($route), ['public_name' => 'Taken over', 'reason' => 'Because I can.', 'keys' => [], 'name' => 'New category']);
    }

    public function test_every_m8_route_refuses_signed_out_callers(): void
    {
        $routes = $this->m8Routes();
        $this->assertSame(19, $routes->count(), 'The matrix reads the M8 routes from the route table');
        foreach ($routes as $route) {
            $response = $this->hit(null, $route);
            $this->assertSame(401, $response->status(), $this->method($route).' '.$route->uri());
            $this->assertStringNotContainsString(self::SECRET, $response->getContent());
        }
    }

    public function test_outsiders_reach_nothing(): void
    {
        // A learner, an employer from elsewhere and a course reviewer: none may use any M8.2 route.
        foreach ([$this->user('youth'), $this->user('employer'), $this->user('learning_reviewer'), $this->user('mentor')] as $outsider) {
            foreach ($this->m8Routes() as $route) {
                $response = $this->hit($outsider, $route);
                $name = $outsider->roles->pluck('slug')->implode(',').' '.$this->method($route).' '.$route->uri();
                $this->assertContains($response->status(), [403, 404], $name);
                $this->assertStringNotContainsString(self::SECRET, $response->getContent(), $name);
                $this->assertStringNotContainsString('Ndola Learning Hub', $response->getContent(), $name);
            }
        }
        $this->assertSame('refused', LearningProvider::findOrFail($this->ids['provider'])->status);
        $this->assertSame(0, DB::table('organisation_member_permissions')->count());
    }

    public function test_a_trainer_reaches_only_their_own_record(): void
    {
        $trainer = $this->user('training_partner');
        foreach ($this->m8Routes() as $route) {
            $response = $this->hit($trainer, $route);
            $name = $this->method($route).' '.$route->uri();
            if (str_starts_with($route->uri(), 'api/v1/learning/provider')) {
                $this->assertLessThan(500, $response->status(), $name);
            } else {
                $this->assertContains($response->status(), [403, 404], $name);
            }
            $this->assertStringNotContainsString(self::SECRET, $response->getContent(), $name);
        }
    }
}
