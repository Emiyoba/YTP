<?php

namespace Tests\Feature\Credits;

use App\Models\User;
use App\Modules\Credits\Models\CreditAccount;
use App\Modules\Credits\Models\CreditEntry;
use App\Modules\Credits\Models\CreditJournal;
use App\Modules\Credits\Services\CreditConflict;
use App\Modules\Credits\Services\CreditLedger;
use App\Modules\Credits\Services\InsufficientCredits;
use App\Modules\Identity\Services\AccountDeletionService;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Tests\Feature\Identity\IdentityTestCase;

/** M4.3 (M4_PLAN §M4.3, D-119; F1, F4, F5, F6): the double-entry credits ledger. */
class CreditLedgerTest extends IdentityTestCase
{
    private User $person;

    private User $staff;

    private CreditLedger $ledger;

    protected function setUp(): void
    {
        parent::setUp();
        $this->person = $this->user('youth');
        $this->staff = $this->user('super_admin');
        $this->ledger = app(CreditLedger::class);
    }

    private function key(): string
    {
        return 'k-'.Str::random(16);
    }

    private function platform(string $code): int
    {
        return (int) CreditAccount::where('code', $code)->value('balance');
    }

    /** Every person's and platform balance equals the sum of its entries, and all entries add to zero. */
    private function assertBooksBalance(): void
    {
        $this->assertSame(0, (int) CreditEntry::sum('amount'));
        foreach (CreditAccount::all() as $account) {
            $this->assertSame((int) $account->entries()->sum('amount'), $account->balance, $account->code ?? 'person');
        }
    }

    public function test_the_example_from_the_plan_ends_at_140_and_the_books_balance(): void
    {
        $this->ledger->award($this->person, 100, 'Starting credits for a youth programme', 'programme', 'pilot-1', $this->key(), $this->staff->id);
        $this->ledger->purchase($this->person, 50, 'Bought 50 credits', (string) Str::uuid(), $this->key());
        $this->ledger->use($this->person, 20, 'Used for a service', 'service', 'svc-1', $this->key());
        $this->ledger->award($this->person, 10, 'Programme award', 'programme', 'pilot-2', $this->key(), $this->staff->id);

        $this->assertSame(140, $this->ledger->balance($this->person));
        $this->assertSame([100, 150, 130, 140], CreditEntry::where('account_id', $this->ledger->accountFor($this->person)->id)->orderBy('created_at')->orderBy('id')->pluck('balance_after')->all());
        $this->assertSame(-50, $this->platform(CreditAccount::SOLD));
        $this->assertSame(-110, $this->platform(CreditAccount::AWARDED));
        $this->assertSame(20, $this->platform(CreditAccount::USED));
        $this->assertBooksBalance();
    }

    public function test_a_balance_never_goes_below_zero(): void
    {
        $this->ledger->purchase($this->person, 10, 'Bought 10 credits', (string) Str::uuid(), $this->key());
        $this->ledger->use($this->person, 8, 'First use', 'service', 'a', $this->key());
        try {
            $this->ledger->use($this->person, 8, 'Second use', 'service', 'b', $this->key());
            $this->fail('spent more than the balance');
        } catch (InsufficientCredits) {
        }
        $this->expectException(InsufficientCredits::class);
        $this->ledger->adjust($this->person, -3, 'Correction', 'request', 'r1', $this->key(), $this->staff->id);
    }

    public function test_a_failed_spend_leaves_nothing_behind(): void
    {
        try {
            $this->ledger->use($this->person, 1, 'Use with nothing', 'service', 'a', $this->key());
        } catch (InsufficientCredits) {
        }
        $this->assertSame(0, CreditJournal::count());
        $this->assertSame(0, $this->ledger->balance($this->person));
    }

    public function test_the_same_key_records_once_and_a_payment_issues_credits_once(): void
    {
        $payment = (string) Str::uuid();
        $first = $this->ledger->purchase($this->person, 50, 'Bought 50 credits', $payment, 'purchase-key-1');
        $again = $this->ledger->purchase($this->person, 50, 'Bought 50 credits', $payment, 'purchase-key-1');
        $this->assertSame($first->id, $again->id);
        $this->assertSame(50, $this->ledger->balance($this->person));

        // The same payment under another key issues nothing more.
        try {
            $this->ledger->purchase($this->person, 50, 'Bought 50 credits', $payment, 'purchase-key-2');
            $this->fail('a payment issued twice');
        } catch (CreditConflict) {
        }
        // The same key for a different movement is refused.
        try {
            $this->ledger->use($this->person, 5, 'Use', 'service', 'x', 'purchase-key-1');
            $this->fail('a key reused');
        } catch (CreditConflict) {
        }
        $this->assertSame(50, $this->ledger->balance($this->person));
        $this->assertBooksBalance();
    }

    public function test_a_reversal_is_a_new_journal_and_happens_once(): void
    {
        $purchase = $this->ledger->purchase($this->person, 50, 'Bought 50 credits', (string) Str::uuid(), $this->key());
        $result = $this->ledger->reverse($purchase, 'Payment refunded as a double charge', 'rev-key-1', $this->staff->id);

        $this->assertSame(50, $result['reversed']);
        $this->assertSame(0, $result['shortfall']);
        $this->assertSame(CreditJournal::REVERSAL, $result['journal']->type);
        $this->assertSame($purchase->id, $result['journal']->reverses_journal_id);
        $this->assertSame(0, $this->ledger->balance($this->person));
        $this->assertNotNull(CreditJournal::find($purchase->id), 'the original is kept');

        // Again, with the same or another key: the same reversal, nothing more.
        $this->assertSame($result['journal']->id, $this->ledger->reverse($purchase, 'again', 'rev-key-1')['journal']->id);
        $this->assertSame($result['journal']->id, $this->ledger->reverse($purchase, 'again', 'rev-key-2')['journal']->id);
        $this->assertSame(2, CreditJournal::count());

        $this->expectException(InvalidArgumentException::class);
        $this->ledger->reverse($result['journal'], 'reverse the reversal', $this->key());
    }

    public function test_a_provider_reversal_takes_back_only_what_is_left_and_reports_the_shortfall(): void
    {
        $purchase = $this->ledger->purchase($this->person, 50, 'Bought 50 credits', (string) Str::uuid(), $this->key());
        $this->ledger->use($this->person, 30, 'Used for a service', 'service', 'svc', $this->key());

        // A full reversal would go below zero, so it is refused.
        try {
            $this->ledger->reverse($purchase, 'Chargeback', $this->key());
            $this->fail('reversed below zero');
        } catch (InsufficientCredits) {
        }

        $result = $this->ledger->reverse($purchase, 'Chargeback by the provider', 'rev-up-1', upToBalance: true);
        $this->assertSame(20, $result['reversed']);
        $this->assertSame(30, $result['shortfall']);
        $this->assertSame(0, $this->ledger->balance($this->person));
        // Asked again, it reports the same.
        $this->assertSame(['reversed' => 20, 'shortfall' => 30], array_intersect_key($this->ledger->reverse($purchase, 'again', 'rev-up-1', upToBalance: true), ['reversed' => 1, 'shortfall' => 1]));
        $this->assertBooksBalance();
    }

    public function test_with_nothing_left_a_provider_reversal_writes_nothing_and_reports_all_as_shortfall(): void
    {
        $purchase = $this->ledger->purchase($this->person, 10, 'Bought 10 credits', (string) Str::uuid(), $this->key());
        $this->ledger->use($this->person, 10, 'Used for a service', 'service', 'svc', $this->key());
        $result = $this->ledger->reverse($purchase, 'Chargeback', $this->key(), upToBalance: true);
        $this->assertNull($result['journal']);
        $this->assertSame(['reversed' => 0, 'shortfall' => 10], ['reversed' => $result['reversed'], 'shortfall' => $result['shortfall']]);
        $this->assertSame(2, CreditJournal::count());
    }

    public function test_spent_credits_can_be_given_back_and_uses_reversed(): void
    {
        $this->ledger->purchase($this->person, 20, 'Bought 20 credits', (string) Str::uuid(), $this->key());
        $use = $this->ledger->use($this->person, 15, 'Used for a service', 'service', 'svc', $this->key());
        $this->ledger->refundUse($this->person, 5, 'Part of the service was not delivered', 'service', 'svc', $this->key());
        $this->assertSame(10, $this->ledger->balance($this->person));

        $this->assertSame(15, $this->ledger->reverse($use, 'Service cancelled', $this->key())['reversed']);
        $this->assertSame(25, $this->ledger->balance($this->person));
        $this->assertBooksBalance();
    }

    public function test_bad_amounts_are_refused(): void
    {
        foreach ([fn () => $this->ledger->purchase($this->person, 0, 'x x x', 'p', $this->key()), fn () => $this->ledger->use($this->person, -5, 'x x x', 's', 'a', $this->key()), fn () => $this->ledger->adjust($this->person, 0, 'x x x', 'r', 'a', $this->key(), $this->staff->id)] as $call) {
            try {
                $call();
                $this->fail('accepted');
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_deleting_the_account_keeps_the_ledger_without_the_person(): void
    {
        $this->ledger->purchase($this->person, 50, 'Bought 50 credits', (string) Str::uuid(), $this->key());
        $account = $this->ledger->accountFor($this->person);
        app(AccountDeletionService::class)->delete($this->person->fresh());

        $kept = CreditAccount::find($account->id);
        $this->assertNull($kept->user_id);
        $this->assertSame(50, $kept->balance);
        $this->assertSame(1, CreditJournal::count());
        $this->assertBooksBalance();
    }
}
