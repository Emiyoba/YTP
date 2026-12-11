<?php

namespace Tests\Feature\Mentorship;

use App\Models\User;
use App\Modules\Mentorship\Models\MentorProfile;
use App\Modules\Mentorship\Models\Mentorship;
use App\Modules\Mentorship\Models\MentorshipRequest;
use App\Modules\Mentorship\Models\MentorTopic;
use App\Modules\Mentorship\Services\MentorshipRequests;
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
