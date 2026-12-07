<?php

namespace Tests\Feature\Payments;

use App\Models\User;
use App\Modules\Credits\Models\CreditJournal;
use App\Modules\Credits\Models\CreditPackage;
use App\Modules\Credits\Models\CreditPackagePrice;
use App\Modules\Credits\Services\CreditLedger;
use App\Modules\Finance\Models\CreditPriceRequest;
use App\Modules\Finance\Models\CreditRequest;
use App\Modules\Finance\Services\CreditRequests;
use App\Modules\Finance\Services\PriceRequests;
use App\Modules\Payments\Models\Payment;
use App\Modules\Payments\Models\PaymentEvent;
use App\Modules\Payments\Models\PaymentOutbox;
use App\Modules\Payments\Services\PaymentLedger;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Group;
use Tests\Feature\Identity\IdentityTestCase;
use Throwable;

/**
 * M4.7 concurrency (M4_PLAN §M4.7, D-123): truly simultaneous work from separate processes, each with its
 * own database connection. The processes are forked, wait together on a PostgreSQL advisory lock, and
 * start at the same moment when the test releases it.
 *
 * These tests need committed rows (another connection cannot see an open transaction), so this class does
 * not wrap each test in a transaction. Afterwards it marks the test database as needing a rebuild, so the
 * next test starts from a freshly migrated and seeded ytp_test (TestCase refuses any other database).
 */
#[Group('concurrency')]
class M4ConcurrencyTest extends IdentityTestCase
{
    private const BARRIER = 474701;

    /** Keeps the parent's connection alive in each child, so a child never closes the parent's socket. */
    private static array $keep = [];

    protected function setUp(): void
    {
        parent::setUp();
        if (! function_exists('pcntl_fork')) {
            $this->markTestSkipped('Needs the pcntl extension (present in the api container).');
        }
        Artisan::call('ytp:credit-packages-test');
    }

    public function beginDatabaseTransaction(): void
    {
        // Deliberately none: see the class comment.
    }

    protected function tearDown(): void
    {
        RefreshDatabaseState::$migrated = false;   // the next test rebuilds ytp_test
        parent::tearDown();
    }

    /**
     * Runs each task in its own process at the same moment.
     *
     * @param  list<Closure(): mixed>  $tasks
     * @return list<array{ok: bool, value?: mixed, error?: string}>
     */
    private function simultaneously(array $tasks): array
    {
        $dir = sys_get_temp_dir().'/ytp-m47-'.Str::random(8);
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
                posix_kill(getmypid(), SIGKILL);   // no destructors, no shutdown handlers
            }
            $pids[] = $pid;
        }

        // Release the barrier only once every process is waiting on it.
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

    private function fundedPerson(int $credits): User
    {
        $person = $this->user('youth');
        app(CreditLedger::class)->purchase($person, $credits, 'Test purchase', (string) Str::uuid(), 'm47-'.Str::random(12));

        return $person;
    }

    public function test_parallel_spends_never_take_the_balance_below_zero(): void
    {
        $person = $this->fundedPerson(50);
        $spend = fn () => fn () => app(CreditLedger::class)->use(User::findOrFail($person->id), 40, 'Test service', 'test', (string) Str::uuid(), 'spend-'.Str::random(12))->id;
        $results = $this->simultaneously([$spend(), $spend(), $spend()]);

        $this->assertSame(1, count(array_filter($results, fn ($r) => $r['ok'])), json_encode($results));
        foreach (array_filter($results, fn ($r) => ! $r['ok']) as $refused) {
            $this->assertStringContainsString('InsufficientCredits', $refused['error']);
        }
        $this->assertSame(10, app(CreditLedger::class)->balance($person));
        $this->assertSame(1, CreditJournal::where('type', CreditJournal::USE)->count());
    }

    public function test_parallel_spends_with_the_same_key_are_recorded_once(): void
    {
        $person = $this->fundedPerson(50);
        $source = (string) Str::uuid();
        $spend = fn () => app(CreditLedger::class)->use(User::findOrFail($person->id), 20, 'Test service', 'test', $source, 'same-key-m47')->id;
        $results = $this->simultaneously([$spend, $spend, $spend]);

        $this->assertSame(30, app(CreditLedger::class)->balance($person), json_encode($results));
        $this->assertSame(1, CreditJournal::where('type', CreditJournal::USE)->count());
        $this->assertSame([true], array_values(array_unique(array_column($results, 'ok'))), json_encode($results));
        $this->assertCount(1, array_unique(array_column($results, 'value')), 'Every process got the same journal');
    }

    public function test_parallel_confirmations_record_one_success_and_deliver_once(): void
    {
        $person = $this->user('youth');
        $id = $this->actingAs($person)->postJson('/api/v1/me/credits/purchases', [
            'package' => 'test-50', 'country' => 'ZM', 'accept_terms' => true, 'idempotency_key' => Str::random(24), 'scenario' => 'succeed',
        ])->assertCreated()->json('data.id');
        $verify = fn () => app(PaymentLedger::class)->verify(Payment::findOrFail($id))->status->value;
        $results = $this->simultaneously([$verify, $verify, $verify, $verify]);

        $this->assertSame(['succeeded'], array_values(array_unique(array_column($results, 'value'))), json_encode($results));
        $this->assertSame(1, PaymentEvent::where('payment_id', $id)->where('to_status', 'succeeded')->count());
        $this->assertSame(1, PaymentOutbox::where('payment_id', $id)->count());
        $this->assertSame(1, CreditJournal::where('source_id', $id)->count());
        $this->assertSame(50, app(CreditLedger::class)->balance($person));
    }

    public function test_two_officers_deciding_the_same_request_at_once_settle_it_once(): void
    {
        $person = $this->user('youth');
        $requester = $this->user('finance_officer');
        $a = $this->user('finance_officer');
        $b = $this->user('super_admin');
        $request = app(CreditRequests::class)->request($requester, $person, CreditRequest::AWARD, 25, 'Graduate programme welcome award');
        $decide = fn (User $officer) => fn () => app(CreditRequests::class)->decide(User::findOrFail($officer->id), $request->id, true, 'Checked against the programme list')->status;
        $results = $this->simultaneously([$decide($a), $decide($b)]);

        $this->assertSame(1, count(array_filter($results, fn ($r) => $r['ok'])), json_encode($results));
        $this->assertSame('approved', $request->refresh()->status);
        $this->assertSame(1, CreditJournal::where('type', CreditJournal::AWARD)->count());
        $this->assertSame(25, app(CreditLedger::class)->balance($person));
    }

    /** M4.8 (D-124, C1): two approvals of different requests for one package; one wins, the other is stale. */
    public function test_two_approvals_of_different_price_requests_for_one_package_at_once_apply_one(): void
    {
        $package = CreditPackage::where('code', 'test-50')->sole();
        $requests = app(PriceRequests::class);
        $first = $requests->requestChange($this->user('finance_officer'), $package, ['zmw_amount' => 6000], 'New kwacha price from the owner');
        $second = $requests->requestChange($this->user('finance_officer'), $package, ['zmw_amount' => 7000], 'Another kwacha price proposal');
        $a = $this->user('finance_officer');
        $b = $this->user('super_admin');
        $approve = fn (User $officer, string $id) => fn () => app(PriceRequests::class)->decide(User::findOrFail($officer->id), $id, true, 'Checked against the price list')->status;
        $results = $this->simultaneously([$approve($a, $first->id), $approve($b, $second->id)]);

        $this->assertSame(1, count(array_filter($results, fn ($r) => $r['ok'])), json_encode($results));
        $loser = collect($results)->first(fn ($r) => ! $r['ok']);
        $this->assertStringContainsString(PriceRequests::STALE, $loser['error']);
        $this->assertSame(1, CreditPackagePrice::where('package_id', $package->id)->where('currency', 'ZMW')->whereNull('valid_until')->count());
        $this->assertContains($package->currentPrice('ZMW')->amount, [6000, 7000]);
        $this->assertSame(1, CreditPriceRequest::whereIn('id', [$first->id, $second->id])->where('status', 'approved')->count());
        $this->assertSame(1, CreditPriceRequest::whereIn('id', [$first->id, $second->id])->where('status', 'requested')->count());
    }
}
