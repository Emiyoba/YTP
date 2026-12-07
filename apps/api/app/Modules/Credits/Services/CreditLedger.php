<?php

namespace App\Modules\Credits\Services;

use App\Models\User;
use App\Modules\Credits\Models\CreditAccount;
use App\Modules\Credits\Models\CreditEntry;
use App\Modules\Credits\Models\CreditJournal;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * The credits ledger (M4.3, D-119; F1, F4, F6). Every movement is a journal of at least two entries
 * that add up to zero: a person's account against one of four platform accounts. The database is
 * the last word on balances (it locks the account, applies each entry and refuses a person's
 * balance below zero); this service adds idempotency, clear errors and a fixed lock order.
 *
 * Nothing here sets a balance directly, and nothing deletes or changes a journal.
 */
class CreditLedger
{
    /** @var array<string, string> platform account code => id */
    private array $platform = [];

    /** Credits issued after a confirmed payment; `$sourceId` is the payment, which issues once. */
    public function purchase(User $user, int $credits, string $reason, string $sourceId, string $key): CreditJournal
    {
        return $this->credit($user, $credits, CreditJournal::PURCHASE, CreditAccount::SOLD, $reason, 'payment', $sourceId, $key, null);
    }

    /** Credits granted through an approved programme (F14); the approval is made in M4.5. */
    public function award(User $user, int $credits, string $reason, string $sourceType, string $sourceId, string $key, string $actorId): CreditJournal
    {
        return $this->credit($user, $credits, CreditJournal::AWARD, CreditAccount::AWARDED, $reason, $sourceType, $sourceId, $key, $actorId);
    }

    /**
     * Spends credits on a service.
     *
     * @throws InsufficientCredits
     */
    public function use(User $user, int $credits, string $reason, string $sourceType, string $sourceId, string $key): CreditJournal
    {
        $this->positive($credits);

        return $this->post(CreditJournal::USE, $reason, $sourceType, $sourceId, $key, null, null, fn () => [
            [$this->accountFor($user)->id, -$credits],
            [$this->platformId(CreditAccount::USED), $credits],
        ], $user);
    }

    /** Gives back spent credits when a service was not delivered. */
    public function refundUse(User $user, int $credits, string $reason, string $sourceType, string $sourceId, string $key, ?string $actorId = null): CreditJournal
    {
        return $this->credit($user, $credits, CreditJournal::REFUND, CreditAccount::USED, $reason, $sourceType, $sourceId, $key, $actorId);
    }

    /**
     * A staff correction (positive or negative); the two-person approval is made in M4.5.
     *
     * @throws InsufficientCredits when it would take a balance below zero
     */
    public function adjust(User $user, int $credits, string $reason, string $sourceType, string $sourceId, string $key, string $actorId): CreditJournal
    {
        if ($credits === 0) {
            throw new InvalidArgumentException('An adjustment cannot be zero.');
        }

        return $this->post(CreditJournal::ADJUSTMENT, $reason, $sourceType, $sourceId, $key, $actorId, null, fn () => [
            [$this->accountFor($user)->id, $credits],
            [$this->platformId(CreditAccount::ADJUSTMENTS), -$credits],
        ], $user);
    }

    /**
     * Reverses a journal with a new one; the original is kept. A journal is reversed at most once.
     * With `$upToBalance`, credits that were given are taken back only as far as the person's
     * balance allows (F5: a bank or provider reversal after some credits were spent); the rest is
     * returned as the shortfall for staff. The balance never goes below zero.
     *
     * @return array{journal: ?CreditJournal, reversed: int, shortfall: int}
     *
     * @throws InsufficientCredits when the full reversal is asked for and the balance is too low
     */
    public function reverse(CreditJournal $original, string $reason, string $key, ?string $actorId = null, bool $upToBalance = false): array
    {
        if ($original->type === CreditJournal::REVERSAL) {
            throw new InvalidArgumentException('A reversal cannot be reversed.');
        }
        $existing = CreditJournal::where('idempotency_key', $key)->first() ?? CreditJournal::where('reverses_journal_id', $original->id)->first();
        if ($existing !== null) {
            return $this->reversalResult($original, $existing);
        }

        $shortfall = 0;
        try {
            $journal = $this->post(CreditJournal::REVERSAL, $reason, 'credit_journal', $original->id, $key, $actorId, $original->id, function () use ($original, $upToBalance, &$shortfall) {
                $lines = $original->entries()->with('account')->get();
                $person = $lines->first(fn (CreditEntry $e) => $e->account->kind === CreditAccount::PERSON);
                $take = $person !== null && $person->amount > 0 ? $person->amount : null;
                if ($take !== null && $upToBalance) {
                    $balance = (int) CreditAccount::whereKey($person->account_id)->value('balance');
                    $shortfall = max(0, $take - $balance);
                    $take -= $shortfall;
                    if ($take === 0) {
                        return [];
                    }

                    return [[$person->account_id, -$take], ...$lines->reject(fn ($e) => $e->id === $person->id)->map(fn ($e) => [$e->account_id, $take])->values()->all()];
                }

                return $lines->map(fn (CreditEntry $e) => [$e->account_id, -$e->amount])->all();
            });
        } catch (UniqueConstraintViolationException) {
            return $this->reversalResult($original, CreditJournal::where('reverses_journal_id', $original->id)->firstOrFail());
        }

        if ($journal === null) {
            return ['journal' => null, 'reversed' => 0, 'shortfall' => $shortfall];
        }

        return ['journal' => $journal, 'reversed' => abs($this->personAmount($journal)), 'shortfall' => $shortfall];
    }

    public function balance(User $user): int
    {
        return (int) CreditAccount::where('user_id', $user->id)->value('balance');
    }

    /** The person's account, created on first use. */
    public function accountFor(User $user): CreditAccount
    {
        $account = CreditAccount::where('user_id', $user->id)->first();
        if ($account !== null) {
            return $account;
        }
        try {
            return CreditAccount::create(['kind' => CreditAccount::PERSON, 'user_id' => $user->id, 'balance' => 0]);
        } catch (UniqueConstraintViolationException) {
            return CreditAccount::where('user_id', $user->id)->firstOrFail();
        }
    }

    private function credit(User $user, int $credits, string $type, string $platform, string $reason, string $sourceType, string $sourceId, string $key, ?string $actorId): CreditJournal
    {
        $this->positive($credits);

        return $this->post($type, $reason, $sourceType, $sourceId, $key, $actorId, null, fn () => [
            [$this->accountFor($user)->id, $credits],
            [$this->platformId($platform), -$credits],
        ], $user);
    }

    /**
     * Writes one journal and its entries in a transaction, after locking the accounts in a fixed
     * order (so two movements never wait on each other in a circle). The same idempotency key
     * returns the journal already written, if it is the same movement.
     *
     * @param  callable(): list<array{0: string, 1: int}>  $lines  account id and signed amount; empty = nothing to write
     *
     * @throws InsufficientCredits
     * @throws CreditConflict
     */
    private function post(string $type, string $reason, string $sourceType, string $sourceId, string $key, ?string $actorId, ?string $reverses, callable $lines, ?User $person = null): ?CreditJournal
    {
        if ($person !== null) {
            $this->accountFor($person);
        }
        $existing = CreditJournal::where('idempotency_key', $key)->first();
        if ($existing !== null) {
            return $this->same($existing, $type, $sourceType, $sourceId);
        }

        try {
            return DB::transaction(function () use ($type, $reason, $sourceType, $sourceId, $key, $actorId, $reverses, $lines) {
                $rows = $lines();
                if ($rows === []) {
                    return null;
                }
                $ids = collect($rows)->pluck(0)->unique()->sort()->values()->all();
                $locked = CreditAccount::whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
                // Re-read the lines now that the accounts are locked (balances may have moved).
                $rows = $lines();
                if ($rows === []) {
                    return null;
                }
                foreach ($rows as [$accountId, $amount]) {
                    $account = $locked[$accountId];
                    if ($account->kind === CreditAccount::PERSON && $account->balance + $amount < 0) {
                        throw new InsufficientCredits;
                    }
                }

                $journal = CreditJournal::create([
                    'type' => $type,
                    'reason' => $reason,
                    'source_type' => $sourceType,
                    'source_id' => $sourceId,
                    'idempotency_key' => $key,
                    'reverses_journal_id' => $reverses,
                    'actor_id' => $actorId,
                ]);
                foreach ($rows as [$accountId, $amount]) {
                    CreditEntry::create(['journal_id' => $journal->id, 'account_id' => $accountId, 'amount' => $amount, 'balance_after' => 0]);
                }
                // Check the zero-sum rule now rather than only at the final commit.
                DB::statement('SET CONSTRAINTS credit_entries_balanced, credit_journals_balanced IMMEDIATE');
                DB::statement('SET CONSTRAINTS credit_entries_balanced, credit_journals_balanced DEFERRED');

                return $journal;
            });
        } catch (UniqueConstraintViolationException) {
            $existing = CreditJournal::where('idempotency_key', $key)->first();
            if ($existing !== null) {
                return $this->same($existing, $type, $sourceType, $sourceId);
            }
            // The source already issued a purchase under another key.
            throw new CreditConflict;
        } catch (QueryException $e) {
            if (str_contains($e->getMessage(), 'Not enough credits.')) {
                throw new InsufficientCredits;
            }
            throw $e;
        }
    }

    private function same(CreditJournal $existing, string $type, string $sourceType, string $sourceId): CreditJournal
    {
        if ($existing->type !== $type || $existing->source_type !== $sourceType || $existing->source_id !== $sourceId) {
            throw new CreditConflict;
        }

        return $existing;
    }

    /** @return array{journal: CreditJournal, reversed: int, shortfall: int} */
    private function reversalResult(CreditJournal $original, CreditJournal $reversal): array
    {
        if ($reversal->type !== CreditJournal::REVERSAL || $reversal->reverses_journal_id !== $original->id) {
            throw new CreditConflict;
        }
        $reversed = abs($this->personAmount($reversal));
        $given = $this->personAmount($original);

        return ['journal' => $reversal, 'reversed' => $reversed, 'shortfall' => $given > 0 ? max(0, $given - $reversed) : 0];
    }

    private function personAmount(CreditJournal $journal): int
    {
        return (int) $journal->entries()->whereHas('account', fn ($q) => $q->where('kind', CreditAccount::PERSON))->value('amount');
    }

    private function platformId(string $code): string
    {
        return $this->platform[$code] ??= (string) CreditAccount::where('code', $code)->value('id');
    }

    private function positive(int $credits): void
    {
        if ($credits <= 0) {
            throw new InvalidArgumentException('A number of credits must be more than zero.');
        }
    }
}
