<?php

namespace Tests\Feature\Learning;

use App\Models\User;
use App\Modules\Learning\Models\LearningCategory;
use App\Modules\Learning\Models\LearningCertificate as Certificate;
use App\Modules\Learning\Models\LearningCohort as Cohort;
use App\Modules\Learning\Models\LearningCohortMember as Member;
use App\Modules\Learning\Models\LearningEnrolment as Enrolment;
use App\Modules\Learning\Models\LearningProvider;
use App\Modules\Learning\Models\LearningQuizAttempt as Attempt;
use App\Modules\Learning\Models\LearningQuizOption;
use App\Modules\Learning\Models\LearningQuizQuestion;
use App\Modules\Learning\Services\Certificates;
use App\Modules\Learning\Services\CohortJoining;
use App\Modules\Learning\Services\Enrolments;
use App\Modules\Learning\Services\LearningKeys;
use App\Modules\Learning\Services\Quizzes;
use App\Modules\Mentorship\Models\OrganisationMemberPermission as Key;
use App\Modules\Opportunities\Models\Organisation;
use App\Modules\Opportunities\Models\OrganisationMember;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Group;
use Tests\Feature\Identity\IdentityTestCase;
use Throwable;

/**
 * M8.11 races (M8_11_PLAN E4, D-265): simultaneous enrolments, completions, quiz starts, certificate requests and
 * cohort joins, each with one good outcome. As MentorshipConcurrencyTest: forked processes, each with its own
 * connection, released together from a PostgreSQL advisory lock. These tests need committed rows, so they run without
 * the per-test transaction and mark ytp_test for a rebuild afterwards.
 */
#[Group('concurrency')]
class M8ConcurrencyTest extends IdentityTestCase
{
    use PublishesCourses;

    private const BARRIER = 881101;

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
        $dir = sys_get_temp_dir().'/ytp-m811-'.Str::random(8);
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

    /** @param list<array{ok: bool, value?: mixed, error?: string}> $results */
    private function assertNoServerError(array $results): void
    {
        foreach ($results as $r) {
            if (! $r['ok']) {
                $this->assertMatchesRegularExpression('/HttpException/', $r['error'], json_encode($results));
            }
        }
    }

    public function test_two_enrolments_at_once_give_one(): void
    {
        $this->makeTrainer();
        [, $slug] = $this->publishCourse();
        $learner = $this->user('youth');
        $enrol = fn () => app(Enrolments::class)->enrol(User::findOrFail($learner->id), $slug)->id;
        $results = $this->simultaneously([$enrol, $enrol, $enrol]);

        $this->assertSame([true, true, true], array_column($results, 'ok'), json_encode($results));
        $this->assertCount(1, array_unique(array_column($results, 'value')), 'Every tap gets the same enrolment');
        $this->assertSame(1, Enrolment::where('user_id', $learner->id)->count());
        $this->assertSame(1, DB::table('learning_enrolment_events')->where('event', 'enrolled')->count());
    }

    public function test_two_completions_of_one_item_give_one_mark_and_one_completion(): void
    {
        $this->makeTrainer();
        [, $slug] = $this->publishCourse();
        $learner = $this->user('youth');
        $enrolment = $this->enrolIn($slug, $learner);
        $required = collect($this->itemsOf($enrolment, $learner))->firstWhere('required', true)['id'];
        $complete = fn () => app(Enrolments::class)->complete(User::findOrFail($learner->id), $enrolment, $required)->status;
        $results = $this->simultaneously([$complete, $complete, $complete]);

        $this->assertSame([true, true, true], array_column($results, 'ok'), json_encode($results));
        $this->assertSame(['completed'], array_values(array_unique(array_column($results, 'value'))));
        $this->assertSame(1, DB::table('learning_item_completions')->where('enrolment_id', $enrolment)->count());
        $this->assertSame(1, DB::table('learning_enrolment_events')->where('enrolment_id', $enrolment)->where('event', 'completed')->count());
    }

    public function test_quiz_starts_at_once_give_one_attempt_and_never_pass_the_limit(): void
    {
        $this->makeTrainer();
        [, $slug] = $this->publishCourse(quiz: true);
        $learner = $this->user('youth');
        $enrolment = $this->enrolIn($slug, $learner);
        $quiz = collect($this->itemsOf($enrolment, $learner))->firstWhere('kind', 'quiz')['id'];
        $quizzes = app(Quizzes::class);
        $start = fn () => app(Quizzes::class)->start(User::findOrFail($learner->id), $enrolment, $quiz)->id;

        // Two taps on Start at once: one attempt, and both get it (K5).
        $results = $this->simultaneously([$start, $start]);
        $this->assertSame([true, true], array_column($results, 'ok'), json_encode($results));
        $this->assertCount(1, array_unique(array_column($results, 'value')));

        // Use up the attempts with wrong answers, up to the last one (3 by default).
        $max = (int) DB::table('learning_items')->where('id', $quiz)->value('max_attempts');
        $this->assertSame(3, $max);
        $question = LearningQuizQuestion::where('item_id', $quiz)->firstOrFail();
        $wrong = LearningQuizOption::where('question_id', $question->id)->where('is_correct', false)->value('id');
        for ($n = 1; $n < $max; $n++) {
            $attempt = $quizzes->start($learner->fresh(), $enrolment, $quiz)->id;
            $quizzes->answer($learner->fresh(), $enrolment, $attempt, $question->id, [$wrong]);
            $quizzes->submit($learner->fresh(), $enrolment, $attempt);
        }

        // The last attempt: started and submitted by several requests at once, never a fourth attempt.
        $results = $this->simultaneously([$start, $start, $start]);
        $this->assertSame([true, true, true], array_column($results, 'ok'), json_encode($results));
        $last = $results[0]['value'];
        $quizzes->answer($learner->fresh(), $enrolment, $last, $question->id, [$wrong]);
        $submit = fn () => app(Quizzes::class)->submit(User::findOrFail($learner->id), $enrolment, $last)->attempt_no;
        $results = $this->simultaneously([$submit, $submit]);
        $this->assertSame([[true, $max], [true, $max]], array_map(fn ($r) => [$r['ok'], $r['value'] ?? null], $results), json_encode($results));
        $results = $this->simultaneously([$start, $start]);
        $this->assertSame([false, false], array_column($results, 'ok'), json_encode($results));
        $this->assertNoServerError($results);
        $this->assertSame($max, Attempt::where('enrolment_id', $enrolment)->count());
        $this->assertSame($max, Attempt::where('enrolment_id', $enrolment)->where('status', Attempt::SUBMITTED)->count());
    }

    public function test_two_certificate_requests_at_once_give_one_certificate(): void
    {
        $this->makeTrainer();
        [, $slug] = $this->publishCourse();
        $learner = $this->user('youth');
        $enrolment = $this->enrolIn($slug, $learner);
        $required = collect($this->itemsOf($enrolment, $learner))->firstWhere('required', true)['id'];
        app(Enrolments::class)->complete($learner->fresh(), $enrolment, $required);
        $issue = fn () => app(Certificates::class)->issue(User::findOrFail($learner->id), $enrolment, 'Mutale Banda')->id;
        $results = $this->simultaneously([$issue, $issue, $issue]);

        $this->assertSame([true, true, true], array_column($results, 'ok'), json_encode($results));
        $this->assertCount(1, array_unique(array_column($results, 'value')), 'Every tap gets the same certificate');
        $this->assertSame(1, Certificate::where('enrolment_id', $enrolment)->count());
        $this->assertSame(1, DB::table('learning_certificate_events')->where('event', 'issued')->count());
    }

    public function test_joining_a_cohorts_last_place_at_once_admits_one(): void
    {
        $this->reviewer = $this->user('learning_reviewer');
        $owner = $this->user('employer');
        $manager = $this->user('employer');
        $org = Organisation::create(['name' => 'Kitwe Skills Trust', 'type' => 'ngo', 'contact_email' => 'trust@example.org']);
        DB::table('organisations')->where('id', $org->id)->update(['verification_status' => 'pending']);
        DB::table('organisations')->where('id', $org->id)->update(['verification_status' => 'verified', 'verified_at' => now(), 'verification_expires_at' => now()->addMonths(12)]);
        OrganisationMember::create(['organisation_id' => $org->id, 'user_id' => $owner->id, 'role' => 'owner', 'joined_at' => now()]);
        $member = OrganisationMember::create(['organisation_id' => $org->id, 'user_id' => $manager->id, 'role' => 'recruiter', 'joined_at' => now()]);
        Key::create(['organisation_member_id' => $member->id, 'permission' => LearningKeys::MANAGER, 'granted_by' => $owner->id, 'granted_at' => now()]);
        $provider = LearningProvider::create(['organisation_id' => $org->id, 'public_name' => 'Kitwe Skills Academy', 'status' => 'approved']);

        // A published course of the organisation, then a cohort with one place and its link switched on.
        $course = $this->actingAsFresh($manager)->postJson(self::AUTHORING.'/courses', ['provider_id' => $provider->id, 'title' => 'Market bookkeeping'])->assertCreated()->json('data.id');
        $this->actingAsFresh($manager)->putJson($this->courseUrl($course, '/draft'), [
            'revision' => 1, 'summary' => 'Keep simple books for a market stall.', 'objectives' => ['Record sales'],
            'category_id' => LearningCategory::where('active', true)->value('id'), 'level' => 'beginner', 'estimated_hours' => 2,
        ])->assertOk();
        $module = $this->actingAsFresh($manager)->postJson($this->courseUrl($course, '/modules'), ['title' => 'Getting started'])->assertCreated()->json('data.modules.0.id');
        $lesson = $this->actingAsFresh($manager)->postJson($this->courseUrl($course, "/modules/{$module}/lessons"), ['title' => 'Why keep books'])->assertCreated()->json('data.modules.0.lessons.0.id');
        $this->actingAsFresh($manager)->postJson($this->courseUrl($course, "/lessons/{$lesson}/items"), ['kind' => 'text', 'title' => 'Welcome', 'body' => 'Books show where money goes.', 'required' => true])->assertCreated();
        $this->trainer = $manager;
        $this->submitAndApprove($course);
        $base = "/api/v1/employer/organisations/{$org->id}/learning";
        $cohort = $this->actingAsFresh($manager)->postJson("{$base}/cohorts", [
            'name' => 'Kitwe traders 2027', 'places' => 1, 'starts_on' => now()->toDateString(), 'course_ids' => [$course],
        ])->assertCreated()->json('data.id');
        $this->actingAsFresh($manager)->postJson("{$base}/cohorts/{$cohort}/open")->assertOk();
        $this->actingAsFresh($manager)->postJson("{$base}/cohorts/{$cohort}/link", ['action' => 'on'])->assertOk();
        $code = Cohort::findOrFail($cohort)->link_code;

        $learners = [$this->user('youth'), $this->user('youth'), $this->user('youth')];
        $join = fn (User $l) => fn () => app(CohortJoining::class)->joinByCode(User::findOrFail($l->id), $code)->id;
        $results = $this->simultaneously(array_map($join, $learners));

        $this->assertSame(1, count(array_filter(array_column($results, 'ok'))), json_encode($results));
        $this->assertNoServerError($results);
        $this->assertSame(1, Member::where('cohort_id', $cohort)->whereNull('left_at')->count());
        $this->assertSame(1, Enrolment::where('course_id', $course)->count(), 'Only the member who got the place is enrolled');
    }
}
