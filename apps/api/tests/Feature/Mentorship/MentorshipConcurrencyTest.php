<?php

namespace Tests\Feature\Mentorship;

use App\Models\User;
use App\Modules\Mentorship\Models\MentorAvailabilityRule;
use App\Modules\Mentorship\Models\MentorProfile;
use App\Modules\Mentorship\Models\Mentorship;
use App\Modules\Mentorship\Models\MentorshipAgreement;
use App\Modules\Mentorship\Models\MentorshipGoal;
use App\Modules\Mentorship\Models\MentorshipMilestone;
use App\Modules\Mentorship\Models\MentorshipMilestoneEvent;
use App\Modules\Mentorship\Models\MentorshipRequest;
use App\Modules\Mentorship\Models\MentorshipSession;
use App\Modules\Mentorship\Models\MentorTopic;
use App\Modules\Mentorship\Services\Agreements;
use App\Modules\Mentorship\Services\FreeTimes;
use App\Modules\Mentorship\Services\MentorshipRequests;
use App\Modules\Mentorship\Services\Milestones;
use App\Modules\Mentorship\Services\Sessions;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Group;
use Tests\Feature\Identity\IdentityTestCase;
use Throwable;

/**
 * M7.4 capacity and one-request-per-pair under truly simultaneous work (M7_4_PLAN §4.6, D-156), as in
 * M4.7: forked processes, each with its own connection, released together from a PostgreSQL advisory
 * lock. These tests need committed rows, so they run without the per-test transaction and mark
 * ytp_test for a rebuild afterwards.
 */
#[Group('concurrency')]
class MentorshipConcurrencyTest extends IdentityTestCase
{
    private const BARRIER = 474702;

    private static array $keep = [];

    protected function setUp(): void
    {
        parent::setUp();
        if (! function_exists('pcntl_fork')) {
            $this->markTestSkipped('Needs the pcntl extension (present in the api container).');
        }
        Notification::fake();
    }

    public function beginDatabaseTransaction(): void
    {
        // Deliberately none: see the class comment.
    }

    protected function tearDown(): void
    {
        RefreshDatabaseState::$migrated = false;
        parent::tearDown();
    }

    /**
     * @param  list<Closure(): mixed>  $tasks
     * @return list<array{ok: bool, value?: mixed, error?: string}>
     */
    private function simultaneously(array $tasks): array
    {
        $dir = sys_get_temp_dir().'/ytp-m74-'.Str::random(8);
        mkdir($dir);
        DB::select('select pg_advisory_lock(?)', [self::BARRIER]);
        self::$keep[] = DB::connection()->getPdo();
        $pids = [];
        foreach ($tasks as $i => $task) {
            $pid = pcntl_fork();
            if ($pid === 0) {
                $result = ['ok' => false, 'error' => 'not started'];
                try {
                    DB::purge();
                    DB::select('select pg_advisory_lock_shared(?)', [self::BARRIER]);
                    $result = ['ok' => true, 'value' => $task()];
                } catch (Throwable $e) {
                    $result = ['ok' => false, 'error' => get_class($e).': '.$e->getMessage()];
                }
                file_put_contents("{$dir}/{$i}.json", json_encode($result));
                posix_kill(getmypid(), SIGKILL);
            }
            $pids[] = $pid;
        }
        $deadline = microtime(true) + 20;
        do {
            usleep(20000);
            $waiting = (int) DB::scalar("select count(*) from pg_locks where locktype = 'advisory' and objid = ? and not granted", [self::BARRIER]);
        } while ($waiting < count($tasks) && microtime(true) < $deadline);
        $this->assertSame(count($tasks), $waiting, 'Every process reached the starting line');
        DB::select('select pg_advisory_unlock(?)', [self::BARRIER]);
        foreach ($pids as $pid) {
            pcntl_waitpid($pid, $status);
        }
        $results = [];
        foreach (array_keys($tasks) as $i) {
            $results[] = json_decode((string) @file_get_contents("{$dir}/{$i}.json"), true) ?? ['ok' => false, 'error' => 'no result'];
            @unlink("{$dir}/{$i}.json");
        }
        @rmdir($dir);

        return $results;
    }

    private function mentor(int $capacity): User
    {
        $mentor = $this->user('mentor');
        $mentor->forceFill(['mentorship_adult_declared_at' => now()])->save();
        $profile = MentorProfile::create(['user_id' => $mentor->id, 'headline' => 'Mentor', 'bio' => str_repeat('Experienced mentor. ', 3),
            'max_active_mentees' => $capacity, 'discoverable' => true]);
        $profile->forceFill(['status' => 'published', 'published_at' => now()])->save();

        return $mentor;
    }

    private function mentee(): User
    {
        $mentee = $this->user('youth');
        $mentee->forceFill(['mentorship_adult_declared_at' => now()])->save();

        return $mentee;
    }

    /** @return array<string, mixed> */
    private function request(User $mentor): array
    {
        return [
            'mentor_profile_id' => MentorProfile::where('user_id', $mentor->id)->value('id'), 'objectives' => 'I want guidance on my first job search.',
            'frequency' => 'weekly', 'duration_months' => 1, 'topics' => [MentorTopic::active()->value('id')],
        ];
    }

    public function test_two_acceptances_for_the_last_place_admit_one(): void
    {
        $mentor = $this->mentor(1);
        $ids = [];
        foreach ([$this->mentee(), $this->mentee(), $this->mentee()] as $mentee) {
            $ids[] = app(MentorshipRequests::class)->send($mentee, $this->request($mentor))->id;
        }
        $accept = fn (string $id) => fn () => app(MentorshipRequests::class)->accept(User::findOrFail($mentor->id), $id)->id;
        $results = $this->simultaneously(array_map($accept, $ids));

        $this->assertSame(1, count(array_filter($results, fn ($r) => $r['ok'])), json_encode($results));
        $this->assertSame(1, Mentorship::where('mentor_id', $mentor->id)->where('status', 'active')->count());
        $this->assertSame(2, MentorshipRequest::where('status', 'pending')->count());
    }

    /** M7.5a (L3, D-161): two mentees booking the mentor's same free time at once; one gets it. */
    public function test_two_bookings_of_one_free_time_admit_one(): void
    {
        $mentor = $this->mentor(3);
        $profile = MentorProfile::where('user_id', $mentor->id)->firstOrFail();
        foreach (range(1, 7) as $day) {
            MentorAvailabilityRule::create(['mentor_profile_id' => $profile->id, 'weekday' => $day, 'starts_at' => '08:00', 'ends_at' => '20:00']);
        }
        $mentorships = [];
        foreach ([$this->mentee(), $this->mentee(), $this->mentee()] as $mentee) {
            $mentorships[] = Mentorship::create(['mentor_id' => $mentor->id, 'mentee_id' => $mentee->id, 'status' => 'active', 'started_at' => now()]);
        }
        $time = app(FreeTimes::class)->for($mentorships[0])[0]['starts_at']->toIso8601ZuluString();
        $book = fn (Mentorship $m) => fn () => app(Sessions::class)->book(User::findOrFail($m->mentee_id), $m->id, ['starts_at' => $time])[0]->id;
        $results = $this->simultaneously(array_map($book, $mentorships));

        $this->assertSame(1, count(array_filter($results, fn ($r) => $r['ok'])), json_encode($results));
        $this->assertSame(1, MentorshipSession::where('organiser_id', $mentor->id)->where('status', 'scheduled')->count());
    }

    /** M7.5a (H23): the mentee confirming a milestone twice at once records one confirmation. */
    public function test_two_confirmations_of_a_milestone_record_one(): void
    {
        $mentor = $this->mentor(3);
        $mentee = $this->mentee();
        $m = Mentorship::create(['mentor_id' => $mentor->id, 'mentee_id' => $mentee->id, 'status' => 'active', 'started_at' => now()]);
        $agreement = MentorshipAgreement::create(['mentorship_id' => $m->id, 'version' => 1, 'status' => 'proposed', 'frequency' => 'weekly', 'expected_months' => 1,
            'ground_rules' => MentorshipAgreement::DEFAULT_GROUND_RULES, 'goals' => [['title' => 'First job']], 'proposed_by' => $mentor->id, 'mentor_accepted_at' => now()]);
        app(Agreements::class)->accept(User::findOrFail($mentee->id), $agreement->id);
        $goal = MentorshipGoal::where('mentorship_id', $m->id)->value('id');
        $milestone = app(Milestones::class)->create(User::findOrFail($mentor->id), $goal, ['title' => 'Send applications']);
        app(Milestones::class)->act(User::findOrFail($mentor->id), $milestone->id, 'mark-done', null);

        $confirm = fn () => app(Milestones::class)->act(User::findOrFail($mentee->id), $milestone->id, 'confirm', null)->status;
        $results = $this->simultaneously([$confirm, $confirm, $confirm]);

        $this->assertSame(1, count(array_filter($results, fn ($r) => $r['ok'])), json_encode($results));
        $this->assertSame('achieved', MentorshipMilestone::find($milestone->id)->status);
        $this->assertSame(1, MentorshipMilestoneEvent::where('milestone_id', $milestone->id)->where('event', 'confirm')->count());
    }

    public function test_simultaneous_requests_to_the_same_mentor_record_one(): void
    {
        $mentor = $this->mentor(3);
        $mentee = $this->mentee();
        $send = fn () => app(MentorshipRequests::class)->send(User::findOrFail($mentee->id), $this->request($mentor))->id;
        $results = $this->simultaneously([$send, $send, $send]);

        $this->assertSame(1, count(array_filter($results, fn ($r) => $r['ok'])), json_encode($results));
        $this->assertSame(1, MentorshipRequest::where('mentee_id', $mentee->id)->count());
    }
}
