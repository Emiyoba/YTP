<?php

namespace Tests\Feature\Credits;

use App\Models\User;
use App\Modules\Credits\Models\CreditAccount;
use App\Modules\Credits\Services\CreditLedger;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Identity\IdentityTestCase;

/** M4.3 database guards (migration 400200): they hold even if the application is bypassed. */
class CreditDatabaseGuardTest extends IdentityTestCase
{
    private User $person;

    private string $account;

    protected function setUp(): void
    {
        parent::setUp();
        $this->person = $this->user('youth');
        $this->account = app(CreditLedger::class)->accountFor($this->person)->id;
    }

    /** Runs the commit-time checks now (the test itself runs inside a transaction that never commits). */
    private const NOW = 'SET CONSTRAINTS credit_entries_balanced, credit_journals_balanced IMMEDIATE';

    private const LATER = 'SET CONSTRAINTS credit_entries_balanced, credit_journals_balanced DEFERRED';

    private function refused(callable $statement, string $why): void
    {
        try {
            DB::transaction(function () use ($statement) {
                $statement();
                DB::statement(self::NOW);
            });
            $this->fail("Accepted: {$why}");
        } catch (QueryException) {
            $this->addToAssertionCount(1);
        } finally {
            DB::statement(self::LATER);
        }
    }

    private function journal(string $type = 'award', array $extra = []): string
    {
        $id = (string) Str::uuid();
        DB::table('credit_journals')->insert($extra + ['id' => $id, 'type' => $type, 'reason' => 'Test movement', 'source_type' => 'test', 'source_id' => Str::random(8), 'idempotency_key' => Str::random(20)]);

        return $id;
    }

    private function entry(string $journal, string $account, int $amount): void
    {
        DB::table('credit_entries')->insert(['id' => (string) Str::uuid(), 'journal_id' => $journal, 'account_id' => $account, 'amount' => $amount, 'balance_after' => 0]);
    }

    private function platform(string $code = CreditAccount::AWARDED): string
    {
        return (string) CreditAccount::where('code', $code)->value('id');
    }

    public function test_the_four_platform_accounts_exist(): void
    {
        $this->assertSame(['adjustments', 'credits_awarded', 'credits_sold', 'credits_used'], CreditAccount::where('kind', 'platform')->orderBy('code')->pluck('code')->all());
    }

    public function test_a_balance_changes_only_through_entries_and_never_below_zero_for_a_person(): void
    {
        $this->refused(fn () => DB::table('credit_accounts')->where('id', $this->account)->update(['balance' => 1000]), 'balance set directly');
        $this->refused(fn () => DB::table('credit_accounts')->insert(['id' => (string) Str::uuid(), 'kind' => 'person', 'user_id' => $this->user('youth')->id, 'balance' => 5, 'created_at' => now(), 'updated_at' => now()]), 'starts with credits');
        $this->refused(fn () => DB::table('credit_accounts')->insert(['id' => (string) Str::uuid(), 'kind' => 'person', 'user_id' => null, 'balance' => 0, 'created_at' => now(), 'updated_at' => now()]), 'person without owner');
        $this->refused(fn () => DB::table('credit_accounts')->where('id', $this->account)->update(['user_id' => $this->user('youth')->id]), 'owner changed');
        $this->refused(fn () => DB::table('credit_accounts')->where('id', $this->account)->delete(), 'deleted');

        $this->refused(function () {
            $j = $this->journal('use');
            $this->entry($j, $this->account, -1);
            $this->entry($j, $this->platform(CreditAccount::USED), 1);
        }, 'below zero');

        // A balanced award goes through, and the database writes the balance and balance after.
        DB::transaction(function () {
            $j = $this->journal();
            $this->entry($j, $this->account, 25);
            $this->entry($j, $this->platform(), -25);
            DB::statement(self::NOW);
            DB::statement(self::LATER);
        });
        $this->assertSame(25, (int) DB::table('credit_accounts')->where('id', $this->account)->value('balance'));
        $this->assertSame(25, (int) DB::table('credit_entries')->where('account_id', $this->account)->value('balance_after'));
    }

    public function test_journals_must_balance_and_have_two_lines(): void
    {
        $this->refused(fn () => $this->journal(), 'a journal without entries');
        $this->refused(function () {
            $j = $this->journal();
            $this->entry($j, $this->account, 10);
        }, 'one line');
        $this->refused(function () {
            $j = $this->journal();
            $this->entry($j, $this->account, 10);
            $this->entry($j, $this->platform(), -9);
        }, 'lines not adding to zero');
        $this->refused(function () {
            $j = $this->journal();
            $this->entry($j, $this->account, 0);
            $this->entry($j, $this->platform(), 0);
        }, 'zero lines');
    }

    public function test_history_cannot_change_and_rules_on_types_sources_and_reversals_hold(): void
    {
        $ledger = app(CreditLedger::class);
        $purchase = $ledger->purchase($this->person, 10, 'Bought 10 credits', 'payment-1', 'k-purchase-1');

        $this->refused(fn () => DB::table('credit_journals')->where('id', $purchase->id)->update(['reason' => 'changed']), 'journal changed');
        $this->refused(fn () => DB::table('credit_journals')->where('id', $purchase->id)->delete(), 'journal deleted');
        $this->refused(fn () => DB::table('credit_entries')->where('journal_id', $purchase->id)->update(['amount' => 99]), 'entry changed');
        $this->refused(fn () => DB::table('credit_entries')->where('journal_id', $purchase->id)->delete(), 'entry deleted');
        $this->refused(fn () => $this->journal('gift'), 'unknown type');
        $this->refused(fn () => $this->journal('award', ['reason' => '  ']), 'no reason');
        $this->refused(fn () => $this->journal('purchase', ['source_type' => 'payment', 'source_id' => 'payment-1']), 'a payment issues twice');
        $this->refused(fn () => $this->journal('reversal'), 'reversal pointing nowhere');
        $this->refused(fn () => $this->journal('award', ['reverses_journal_id' => $purchase->id]), 'non-reversal pointing back');

        $reversal = $ledger->reverse($purchase, 'Double charge refunded', 'k-reverse-1')['journal'];
        $this->refused(fn () => $this->journal('reversal', ['reverses_journal_id' => $purchase->id]), 'reversed twice');
        $this->refused(fn () => $this->journal('reversal', ['reverses_journal_id' => $reversal->id]), 'a reversal reversed');
    }
}
