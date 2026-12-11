<?php

namespace Tests\Feature\Opportunities;

use App\Models\User;
use App\Modules\Cvs\Models\CvVersion;
use App\Modules\Opportunities\Models\Application;
use App\Modules\Opportunities\Models\OrganisationMember;
use App\Modules\Opportunities\Models\Posting;
use App\Modules\Talent\Models\Province;
use App\Modules\Talent\Models\TalentExperience;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Documents\DocumentsTestCase;

/**
 * M3.8 (M3_PLAN §M3.8 Tests, D-113): the M3 security suite.
 *  - Permissions: every M3 route (read from the route table, so new routes are covered) refuses
 *    signed-out callers and people without the permission it needs.
 *  - Ownership: another organisation's organisation, members, postings, applications, notices,
 *    talent search and verification all answer 404, as do another person's applications.
 *  - Timing: duplicate applications, the last owner, and applying at the closing time. Truly
 *    simultaneous requests are stopped by the database (unique keys, row locks and the guards
 *    tested in the *DatabaseGuardTest classes); here each race is replayed in order.
 */
class M3SecurityTest extends DocumentsTestCase
{
    /** The authenticated M3 routes (public browsing and signed file links are excluded). */
    private const M3_URIS = '#^api/v1/(employer/|admin/organisations|admin/opportunity-moderation|me/(applications|saved-opportunities|talent-invitations|profile-views|notifications|organisation-invitations)|opportunity-reports)#';

    private User $ownerA;

    private User $ownerB;

    private string $orgA;

    private string $orgB;

    private string $postingB;

    private string $applicationB;

    private User $applicant;

    protected function setUp(): void
    {
        parent::setUp();
        [$this->ownerA, $this->orgA] = $this->organisation('Kafue Agro Ltd');
        [$this->ownerB, $this->orgB] = $this->organisation('Copperbelt Solar Ltd');
        $this->postingB = $this->publish($this->ownerB, $this->orgB);
        [$this->applicant, $cv] = $this->youngPerson();
        $this->applicationB = $this->actingAs($this->applicant)->postJson('/api/v1/me/applications', ['posting_id' => $this->postingB, 'cv_version_id' => $cv])
            ->assertCreated()->json('data.id');
    }

    /** @return array{0: User, 1: string} */
    private function organisation(string $name): array
    {
        $owner = User::factory()->withRoles('employer')->create();
        $id = $this->actingAs($owner)->postJson('/api/v1/employer/organisations', ['name' => $name, 'type' => 'company', 'contact_email' => 'hiring@'.Str::slug($name).'.example'])
            ->assertCreated()->json('data.id');
        DB::table('organisations')->where('id', $id)->update(['verification_status' => 'pending']);
        DB::table('organisations')->where('id', $id)->update(['verification_status' => 'verified', 'verified_at' => now(), 'verification_expires_at' => now()->addYear()]);

        return [$owner, $id];
    }

    private function publish(User $owner, string $org): string
    {
        $id = $this->actingAs($owner)->postJson("/api/v1/employer/organisations/{$org}/postings", [
            'type' => 'job', 'title' => 'Solar technician', 'description' => 'Install systems.', 'responsibilities' => 'Install panels.',
            'requirements' => 'A certificate.', 'experience_level' => 'entry', 'province_id' => Province::where('slug', 'copperbelt')->value('id'),
            'work_arrangement' => 'on_site', 'employment_type' => 'full_time', 'openings' => 1,
            'closing_date' => now('Africa/Lusaka')->addDays(30)->toDateString(),
        ])->assertCreated()->json('data.id');
        $this->actingAs($owner)->postJson("/api/v1/employer/organisations/{$org}/postings/{$id}/publish", ['confirm_no_fees' => true])->assertOk();

        return $id;
    }

    /** @return array{0: User, 1: string} a young person with a saved CV version */
    private function youngPerson(): array
    {
        $user = $this->youth();
        $this->saveProfile($user)->assertSuccessful();
        (new TalentExperience)->forceFill(['user_id' => $user->id, 'type' => 'employment', 'title' => 'Electrician', 'organisation' => 'ZESCO',
            'start_date' => '2023-01-01', 'is_current' => true, 'position' => 0])->save();
        $cv = $this->actingAs($user)->postJson('/api/v1/me/cvs', ['title' => 'CV', 'template' => 'classic'])->assertCreated()->json('data.id');
        $this->actingAs($user)->postJson("/api/v1/me/cvs/{$cv}/versions")->assertCreated();

        return [$user, CvVersion::where('cv_id', $cv)->value('id')];
    }

    /** @return Collection<int, RoutingRoute> */
    private function m3Routes(): Collection
    {
        return collect(Route::getRoutes()->getRoutes())->filter(fn (RoutingRoute $r) => preg_match(self::M3_URIS, $r->uri()) === 1)->values();
    }

    /** The route's URI with organisation B's real ids, and a random id for anything else. @return array{0: string, 1: bool} the path and whether every id is real */
    private function fill(RoutingRoute $route, ?string $organisation = null, ?string $posting = null): array
    {
        $real = true;
        $path = preg_replace_callback('/\{(\w+)\??\}/', function ($m) use (&$real, $organisation, $posting, $route) {
            // A parameter limited to a list of words (`whereIn`, for example a programme's {action}) gets the first word.
            $where = $route->wheres[$m[1]] ?? null;
            if (is_string($where) && preg_match('/^[a-z_]+(\|[a-z_]+)*$/', $where)) {
                return explode('|', $where)[0];
            }

            return match ($m[1]) {
                'organisation' => $organisation ?? $this->orgB,
                'posting' => $posting ?? $this->postingB,
                'application' => $this->applicationB,
                default => (function () use (&$real) {
                    $real = false;

                    return (string) Str::uuid();
                })(),
            };
        }, $route->uri());

        return ['/'.$path, $real];
    }

    private function hit(?User $user, RoutingRoute $route, string $path): TestResponse
    {
        $this->resetRateLimits();
        $this->freshRequestGuards();
        $this->flushSession();
        $method = collect($route->methods())->first(fn ($m) => $m !== 'HEAD');
        if ($user !== null) {
            $this->actingAsFresh($user);
        }

        return $this->json($method, $path, []);
    }

    /** @return list<string> the permissions a route's can: middleware asks for */
    private function permissions(RoutingRoute $route): array
    {
        return collect($route->gatherMiddleware())->filter(fn ($m) => is_string($m) && str_starts_with($m, 'can:'))->map(fn ($m) => substr($m, 4))->values()->all();
    }

    public function test_every_m3_route_refuses_signed_out_callers_and_people_without_its_permission(): void
    {
        $routes = $this->m3Routes();
        $this->assertGreaterThanOrEqual(65, $routes->count(), 'The matrix reads the M3 routes from the route table');

        $youth = User::factory()->withRoles('youth')->create();
        $employer = User::factory()->withRoles('employer')->create();
        $checked = 0;
        foreach ($routes as $route) {
            [$path, $real] = $this->fill($route);
            $name = implode('|', $route->methods()).' '.$route->uri();
            $this->assertSame(401, $this->hit(null, $route, $path)->status(), "{$name}: signed out");

            $permissions = $this->permissions($route);
            $outsiders = match (true) {
                in_array('organisations.verify', $permissions, true), in_array('opportunities.moderate', $permissions, true) => [$youth, $employer],
                in_array('workspace.employer.access', $permissions, true) => [$youth],
                in_array('talent.profile.manage', $permissions, true) => [$employer],
                default => [],
            };
            foreach ($outsiders as $outsider) {
                $status = $this->hit($outsider, $route, $path)->status();
                $real ? $this->assertSame(403, $status, "{$name}: without permission")
                    : $this->assertContains($status, [403, 404], "{$name}: without permission");
                $checked++;
            }
        }
        $this->assertGreaterThan(60, $checked);
    }

    private function assertNotFoundOrUnknown(TestResponse $other, TestResponse $unknown, string $message): void
    {
        if ($other->status() === 404) {
            $this->assertSame(404, $other->status(), $message);

            return;
        }
        $this->assertSame(422, $other->status(), $message);
        $this->assertSame([$unknown->status(), $unknown->json()], [$other->status(), $other->json()], "{$message}: must match a non-existent record");
    }

    public function test_another_organisations_records_answer_404(): void
    {
        $routes = $this->m3Routes()->filter(fn (RoutingRoute $r) => str_contains($r->uri(), '{organisation}') && str_starts_with($r->uri(), 'api/v1/employer/'));
        $this->assertGreaterThanOrEqual(30, $routes->count());
        foreach ($routes as $route) {
            $name = implode('|', $route->methods()).' '.$route->uri();
            // Organisation B's ids, asked by A's owner: 404, or (where the body is validated before
            // the lookup) exactly the answer a non-existent organisation gets, so nothing is revealed.
            [$path] = $this->fill($route);
            [$unknown] = $this->fill($route, (string) Str::uuid(), (string) Str::uuid());
            $this->assertNotFoundOrUnknown($this->hit($this->ownerA, $route, $path), $this->hit($this->ownerA, $route, $unknown), "{$name}: another organisation");
            // B's posting under A's own organisation.
            if (str_contains($route->uri(), '{posting}')) {
                [$path] = $this->fill($route, $this->orgA);
                [$unknown] = $this->fill($route, $this->orgA, (string) Str::uuid());
                $this->assertNotFoundOrUnknown($this->hit($this->ownerA, $route, $path), $this->hit($this->ownerA, $route, $unknown), "{$name}: another organisation's posting");
            }
        }

        // Nothing changed in B.
        $this->assertSame(Posting::PUBLISHED, Posting::findOrFail($this->postingB)->status);
        $this->assertSame(Application::SUBMITTED, Application::findOrFail($this->applicationB)->status);
        $this->assertSame(1, OrganisationMember::where('organisation_id', $this->orgB)->count());

        // Another young person cannot see or act on the application.
        [$other] = $this->youngPerson();
        foreach (['GET' => '', 'POST' => '/withdraw', 'DELETE' => ''] as $method => $suffix) {
            $this->actingAs($other)->json($method, "/api/v1/me/applications/{$this->applicationB}{$suffix}")->assertNotFound();
        }
    }

    public function test_races_duplicate_applications_the_last_owner_and_the_closing_time(): void
    {
        // The same application sent twice: one is kept.
        $cv = CvVersion::whereHas('cv', fn ($q) => $q->where('user_id', $this->applicant->id))->value('id');
        $this->actingAs($this->applicant)->postJson('/api/v1/me/applications', ['posting_id' => $this->postingB, 'cv_version_id' => $cv])
            ->assertUnprocessable()->assertJsonValidationErrors('posting');
        $this->assertSame(1, Application::where('user_id', $this->applicant->id)->count());

        // Two owners demote each other: the second change is refused, so one owner always remains.
        $second = User::factory()->withRoles('employer')->create();
        $secondMember = OrganisationMember::create(['organisation_id' => $this->orgB, 'user_id' => $second->id, 'role' => 'owner'])->id;
        $firstMember = OrganisationMember::where('organisation_id', $this->orgB)->where('user_id', $this->ownerB->id)->value('id');
        $url = "/api/v1/employer/organisations/{$this->orgB}/members";
        $this->actingAs($this->ownerB)->patchJson("{$url}/{$secondMember}", ['role' => 'recruiter'])->assertOk();
        $this->actingAsFresh($second)->patchJson("{$url}/{$firstMember}", ['role' => 'recruiter'])->assertForbidden();
        $this->actingAsFresh($this->ownerB)->patchJson("{$url}/{$firstMember}", ['role' => 'recruiter'])->assertUnprocessable();
        $this->assertSame(1, OrganisationMember::where('organisation_id', $this->orgB)->where('role', 'owner')->count());

        // Applying at the closing time: one second before is accepted, at the time itself refused.
        $closes = Posting::findOrFail($this->postingB)->closes_at;
        [$early, $earlyCv] = $this->youngPerson();
        [$late, $lateCv] = $this->youngPerson();
        Carbon::setTestNow($closes->copy()->subSecond());
        $this->actingAsFresh($early)->postJson('/api/v1/me/applications', ['posting_id' => $this->postingB, 'cv_version_id' => $earlyCv])->assertCreated();
        Carbon::setTestNow($closes->copy());
        $refused = $this->actingAsFresh($late)->postJson('/api/v1/me/applications', ['posting_id' => $this->postingB, 'cv_version_id' => $lateCv]);
        $this->assertContains($refused->status(), [404, 422], 'A closed posting takes no application');
        $this->assertSame(0, Application::where('user_id', $late->id)->count());
    }
}
