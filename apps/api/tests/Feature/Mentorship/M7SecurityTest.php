<?php

namespace Tests\Feature\Mentorship;

use App\Models\User;
use App\Modules\Mentorship\Models\MentorProfile;
use App\Modules\Mentorship\Models\Mentorship;
use App\Modules\Mentorship\Models\MentorshipActionItem;
use App\Modules\Mentorship\Models\MentorshipAgreement;
use App\Modules\Mentorship\Models\MentorshipGoal;
use App\Modules\Mentorship\Models\MentorshipMaterialShare;
use App\Modules\Mentorship\Models\MentorshipMilestone;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Identity\IdentityTestCase;

/**
 * M7.11 (M7_11_PLAN V2 and V3, M7_PLAN §7): the M7 security suite.
 *  - Every mentorship route, read from the route table so new routes are covered, refuses signed-out callers.
 *  - A signed-in outsider (mentor, youth and employer roles, but in nobody's mentorship and no organisation's
 *    member) gets no record of a real mentorship: 403 or 404, or exactly the answer an unknown id gets; never a
 *    success outside the public pages; never a server error; and no private text in any answer.
 *  - Private text lives in one place: after a full flow, the meeting link, messages, private notes, unshared
 *    reflections, shared notes and agenda items are found only in their own tables, and in no email.
 */
class M7SecurityTest extends IdentityTestCase
{
    private const NOW = '2027-01-04 06:00:00';

    /** The authenticated M7 routes. */
    private const M7_URIS = '#^api/v1/(mentorship/|admin/mentorship/|employer/organisations/\{organisation\}/mentorship)#';

    /** Routes that show published content to any signed-in person by design (M7_PLAN §4.4, §4.11). */
    private const PUBLIC_READS = [
        'GET api/v1/mentorship/mentors/{profile}',
        'GET api/v1/mentorship/organisations/{organisation}',
        'GET api/v1/mentorship/programmes/{programme}',
    ];

    private const LINK = 'https://meet.google.com/sec-retx-qzv';

    private const SECRETS = [
        'link' => self::LINK,
        'message' => 'SECRET-MESSAGE-Q7F3',
        'private_note' => 'SECRET-PRIVATE-NOTE-Q7F3',
        'reflection' => 'SECRET-REFLECTION-Q7F3',
        'shared_note' => 'SECRET-SHARED-NOTE-Q7F3',
        'agenda' => 'SECRET-AGENDA-Q7F3',
        'material' => 'https://docs.example.org/secret-guide-q7f3',
        'mentee_name' => 'Qzvmentee',
    ];

    /** Where each secret may be stored: table.column. */
    private const HOMES = [
        'link' => ['mentorship_sessions.meeting_link'],
        'message' => ['mentorship_messages.body'],
        'private_note' => ['mentorship_private_notes.body'],
        'reflection' => ['mentorship_reflections.body'],
        'shared_note' => ['mentorship_shared_notes.body', 'mentorship_shared_note_versions.body'],
        'agenda' => ['mentorship_session_agenda_items.text'],
    ];

    private User $mentor;

    private User $mentee;

    private User $outsider;

    private Mentorship $mentorship;

    /** @var array<string, string> route parameter name => a real id */
    private array $ids = [];

    protected function setUp(): void
    {
        parent::setUp();
        RateLimiter::for('mentorship-writes', fn () => Limit::none());
        $this->travelTo(CarbonImmutable::parse(self::NOW, 'UTC'));
        $this->world();
    }

    private function declared(User $user): User
    {
        $user->forceFill(['mentorship_adult_declared_at' => now()])->save();

        return $user;
    }

    /** A mentorship with every kind of private record, made through the API wherever one exists. */
    private function world(): void
    {
        $this->mentor = $this->declared($this->user('mentor', 'youth'));
        $profile = MentorProfile::create(['user_id' => $this->mentor->id, 'headline' => 'Engineer mentoring graduates', 'bio' => str_repeat('Experienced mentor. ', 3),
            'max_active_mentees' => 3, 'discoverable' => true]);
        $profile->forceFill(['status' => 'published', 'published_at' => now()])->save();
        $this->mentee = $this->declared($this->user('youth'));
        $this->mentee->forceFill(['last_name' => self::SECRETS['mentee_name']])->save();
        $this->outsider = $this->declared($this->user('mentor', 'youth', 'employer'));
        $m = $this->mentorship = Mentorship::create(['mentor_id' => $this->mentor->id, 'mentee_id' => $this->mentee->id, 'status' => 'active', 'started_at' => now()]);
        $base = "/api/v1/mentorship/mentorships/{$m->id}";

        // Agreement, goal and milestone.
        $this->actingAsFresh($this->mentor)->postJson("{$base}/agreements", ['frequency' => 'fortnightly', 'expected_months' => 3,
            'communication' => 'Messages in YTP between sessions.', 'ground_rules' => MentorshipAgreement::DEFAULT_GROUND_RULES,
            'goals' => [['title' => 'Find a first engineering job']]])->assertCreated();
        $agreement = MentorshipAgreement::where('mentorship_id', $m->id)->value('id');
        $this->actingAsFresh($this->mentee)->postJson("/api/v1/mentorship/agreements/{$agreement}/accept")->assertOk();
        $goal = MentorshipGoal::where('mentorship_id', $m->id)->value('id');
        $this->actingAsFresh($this->mentor)->postJson("/api/v1/mentorship/goals/{$goal}/milestones", ['title' => 'Send five applications', 'done_means' => 'Five sent'])->assertCreated();

        // A scheduled session with a meeting link and an agenda item.
        $session = $this->actingAsFresh($this->mentor)->postJson("{$base}/sessions", ['mode' => 'propose', 'starts_at' => '2027-01-06T10:00:00Z', 'duration_minutes' => 60])
            ->assertCreated()->json('data.id');
        $this->actingAsFresh($this->mentee)->postJson("/api/v1/mentorship/sessions/{$session}/confirm")->assertOk();
        $this->actingAsFresh($this->mentor)->putJson("/api/v1/mentorship/sessions/{$session}/link", ['meeting_link' => self::LINK])->assertOk();
        $this->actingAsFresh($this->mentee)->postJson("/api/v1/mentorship/sessions/{$session}/agenda", ['text' => self::SECRETS['agenda']])->assertSuccessful();

        // A message, a private note, an unshared reflection, an action item and a shared link.
        $this->actingAsFresh($this->mentee)->postJson("{$base}/messages", ['body' => self::SECRETS['message']])->assertSuccessful();
        $this->actingAsFresh($this->mentee)->postJson('/api/v1/mentorship/private-notes', ['mentorship_id' => $m->id, 'body' => self::SECRETS['private_note']])->assertSuccessful();
        $this->actingAsFresh($this->mentee)->postJson("{$base}/reflections", ['body' => self::SECRETS['reflection'], 'shared' => false])->assertSuccessful();
        $this->actingAsFresh($this->mentor)->postJson("{$base}/actions", ['title' => 'Send the CV draft', 'owner' => 'mentee'])->assertCreated();
        $material = $this->actingAsFresh($this->mentor)->postJson('/api/v1/mentorship/library', ['kind' => 'link', 'title' => 'Interview guide', 'usage' => 'own',
            'url' => self::SECRETS['material']])->assertCreated()->json('data.id');
        $this->actingAsFresh($this->mentor)->postJson("/api/v1/mentorship/library/{$material}/shares", ['mentorship_ids' => [$m->id]])->assertOk();

        // The session starts; the mentor writes the shared note.
        $this->travelTo(CarbonImmutable::parse('2027-01-06 10:30:00', 'UTC'));
        $this->actingAsFresh($this->mentor)->putJson("/api/v1/mentorship/sessions/{$session}/shared-note", ['body' => self::SECRETS['shared_note']])->assertOk();

        // Another organisation, which the outsider is not a member of.
        $owner = $this->user('employer');
        $organisation = $this->actingAsFresh($owner)->postJson('/api/v1/employer/organisations', ['name' => 'Kafue Mentoring Trust', 'type' => 'ngo',
            'contact_email' => 'hello@kafue-mentoring.example'])->assertCreated()->json('data.id');

        $this->ids = [
            'mentorship' => $m->id,
            'session' => $session,
            'agreement' => $agreement,
            'goal' => $goal,
            'milestone' => MentorshipMilestone::where('mentorship_id', $m->id)->value('id'),
            'message' => (string) DB::table('mentorship_messages')->where('mentorship_id', $m->id)->value('id'),
            'note' => (string) DB::table('mentorship_private_notes')->where('mentorship_id', $m->id)->value('id'),
            'reflection' => (string) DB::table('mentorship_reflections')->where('mentorship_id', $m->id)->value('id'),
            'action' => MentorshipActionItem::where('mentorship_id', $m->id)->value('id'),
            'material' => $material,
            'share' => MentorshipMaterialShare::where('mentorship_id', $m->id)->value('id'),
            'profile' => $profile->id,
            'organisation' => $organisation,
            'agenda' => (string) DB::table('mentorship_session_agenda_items')->where('session_id', $session)->value('id'),
            'shared_note' => (string) DB::table('mentorship_shared_notes')->where('session_id', $session)->value('id'),
        ];
    }

    /** @return Collection<int, RoutingRoute> */
    private function m7Routes(): Collection
    {
        return collect(Route::getRoutes()->getRoutes())->filter(fn (RoutingRoute $r) => preg_match(self::M7_URIS, $r->uri()) === 1)->values();
    }

    private function method(RoutingRoute $route): string
    {
        return collect($route->methods())->first(fn ($m) => $m !== 'HEAD');
    }

    private function routeName(RoutingRoute $route): string
    {
        return $this->method($route).' '.$route->uri();
    }

    /**
     * The route's path with real ids where the world has one (unless $unknown), and a random id otherwise.
     *
     * @return array{0: string, 1: bool} the path, and whether every id in it is real
     */
    private function fill(RoutingRoute $route, bool $unknown = false): array
    {
        $real = true;
        $path = preg_replace_callback('/\{(\w+)\??\}/', function ($m) use (&$real, $route, $unknown) {
            // A parameter limited to a list of words (`whereIn`) gets the first word.
            $where = $route->wheres[$m[1]] ?? null;
            if (is_string($where) && preg_match('/^[a-z_-]+(\|[a-z_-]+)*$/', $where)) {
                return explode('|', $where)[0];
            }
            $key = match (true) {
                $m[1] === 'item' && str_contains($route->uri(), 'agenda-items') => 'agenda',
                $m[1] === 'note' && str_contains($route->uri(), 'shared-notes') => 'shared_note',
                $m[1] === 'action' && str_starts_with($route->uri(), 'api/v1/mentorship/actions/') => 'action',
                $m[1] === 'item', $m[1] === 'action' => null,
                default => $m[1],
            };
            if (! $unknown && $key !== null && isset($this->ids[$key])) {
                return $this->ids[$key];
            }
            $real = false;

            return (string) Str::uuid();
        }, $route->uri());

        return ['/'.$path, $real];
    }

    private function hit(?User $user, RoutingRoute $route, string $path): TestResponse
    {
        $this->resetRateLimits();
        $this->freshRequestGuards();
        $this->flushSession();
        if ($user !== null) {
            $this->actingAsFresh($user);
        }

        return $this->json($this->method($route), $path, []);
    }

    private function assertNoSecrets(string $content, string $where): void
    {
        foreach (self::SECRETS as $label => $secret) {
            $this->assertStringNotContainsString($secret, $content, "{$where} shows the {$label}");
        }
    }

    public function test_every_m7_route_refuses_signed_out_callers(): void
    {
        $routes = $this->m7Routes();
        $this->assertGreaterThanOrEqual(200, $routes->count(), 'The matrix reads the M7 routes from the route table');
        foreach ($routes as $route) {
            [$path] = $this->fill($route);
            $response = $this->hit(null, $route, $path);
            $this->assertSame(401, $response->status(), "{$this->routeName($route)}: signed out");
            $this->assertNoSecrets($response->getContent(), $this->routeName($route));
        }
    }

    public function test_an_outsider_reaches_no_record_of_someone_elses_mentorship(): void
    {
        // The two people themselves see their records, so the checks below are not empty.
        $own = $this->actingAsFresh($this->mentee)->getJson("/api/v1/mentorship/sessions/{$this->ids['session']}")->assertOk();
        $this->assertSame(self::LINK, $own->json('data.meeting_link'));
        $this->assertStringContainsString(self::SECRETS['message'], $this->actingAsFresh($this->mentor)->getJson("/api/v1/mentorship/mentorships/{$this->mentorship->id}/messages")->getContent());

        $checked = 0;
        foreach ($this->m7Routes() as $route) {
            $name = $this->routeName($route);
            [$path, $real] = $this->fill($route);
            $response = $this->hit($this->outsider, $route, $path);
            $status = $response->status();
            $this->assertLessThan(500, $status, "{$name}: server error {$response->getContent()}");
            $this->assertNoSecrets($response->getContent(), "{$name} (outsider)");
            $hasIds = str_contains($route->uri(), '{');
            if (! $hasIds || in_array($name, self::PUBLIC_READS, true)) {
                continue;
            }
            $this->assertFalse($status >= 200 && $status < 300, "{$name}: the outsider got {$status}");
            if ($real && ! in_array($status, [403, 404], true)) {
                // Validation that runs before the lookup must not reveal that the record exists.
                [$unknownPath] = $this->fill($route, true);
                $unknown = $this->hit($this->outsider, $route, $unknownPath);
                $this->assertSame([$unknown->status(), $unknown->json()], [$status, $response->json()], "{$name}: answers differently from an unknown id");
            }
            $checked++;
        }
        $this->assertGreaterThan(150, $checked);

        // Nothing the outsider tried changed the mentorship.
        $this->assertSame('active', $this->mentorship->fresh()->status);
        $this->actingAsFresh($this->mentee)->getJson("/api/v1/mentorship/sessions/{$this->ids['session']}")->assertOk()
            ->assertJsonPath('data.meeting_link', self::LINK)->assertJsonPath('data.status', 'scheduled');
    }

    public function test_private_text_is_stored_only_in_its_own_table_and_never_emailed(): void
    {
        $found = [];
        $columns = DB::select("SELECT table_name, column_name FROM information_schema.columns c
            WHERE table_schema = 'public' AND data_type IN ('text', 'character varying', 'json', 'jsonb')
              AND EXISTS (SELECT 1 FROM information_schema.tables t WHERE t.table_schema = 'public' AND t.table_name = c.table_name AND t.table_type = 'BASE TABLE')");
        $this->assertGreaterThan(100, count($columns));
        foreach ($columns as $c) {
            $values = DB::table($c->table_name)->whereRaw('"'.$c->column_name.'"::text LIKE ANY (?)', ['{'.implode(',', array_map(fn ($s) => '"%'.$s.'%"', array_intersect_key(self::SECRETS, self::HOMES))).'}'])
                ->pluck($c->column_name);
            foreach ($values as $value) {
                foreach (self::HOMES as $label => $homes) {
                    if (str_contains((string) $value, self::SECRETS[$label])) {
                        $found[$label][] = "{$c->table_name}.{$c->column_name}";
                    }
                }
            }
        }
        // D-219: compared as sorted lists; information_schema returns columns in no fixed order.
        foreach (self::HOMES as $label => $homes) {
            $where = array_values(array_unique($found[$label] ?? []));
            sort($homes);
            sort($where);
            $this->assertSame($homes, $where, "Where the {$label} is stored");
        }

        // The emails sent during the flow (proposal, confirmation, message) carry none of it.
        $emails = app('mail.manager')->mailer('array')->getSymfonyTransport()->messages();
        $this->assertGreaterThan(0, count($emails), 'The flow sends emails');
        foreach ($emails as $email) {
            foreach (array_keys(self::HOMES) as $label) {
                $this->assertStringNotContainsString(self::SECRETS[$label], $email->toString(), "An email carries the {$label}");
            }
        }
    }
}
