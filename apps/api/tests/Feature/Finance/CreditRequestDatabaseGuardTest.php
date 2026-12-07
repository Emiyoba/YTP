<?php

namespace Tests\Feature\Finance;

use App\Modules\Finance\Services\CreditRequests;
use App\Modules\Identity\Services\AccountDeletionService;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Identity\IdentityTestCase;

/** M4.5 credit request guards (migration 400400): they hold even if the application is bypassed. */
class CreditRequestDatabaseGuardTest extends IdentityTestCase
{
    private function refused(callable $statement, string $why): void
    {
        try {
            DB::transaction($statement);
            $this->fail("Accepted: {$why}");
        } catch (QueryException) {
            $this->addToAssertionCount(1);
        }
    }

    public function test_credit_requests_hold_their_rules(): void
    {
        $person = $this->user('youth');
        $a = $this->user('finance_officer');
        $b = $this->user('finance_officer');
        $row = fn (array $extra = []) => $extra + ['id' => (string) Str::uuid(), 'kind' => 'award', 'user_id' => $person->id, 'credits' => 10, 'note' => 'Programme award for testing.', 'status' => 'requested', 'requested_by' => $a->id, 'created_at' => now(), 'updated_at' => now()];

        $this->refused(fn () => DB::table('credit_requests')->insert($row(['credits' => -5])), 'negative award');
        $this->refused(fn () => DB::table('credit_requests')->insert($row(['kind' => 'adjustment', 'credits' => 0])), 'zero adjustment');
        $this->refused(fn () => DB::table('credit_requests')->insert($row(['note' => 'short'])), 'no real note');
        $this->refused(fn () => DB::table('credit_requests')->insert($row(['status' => 'approved', 'decided_at' => now()])), 'starts approved');
        $this->refused(fn () => DB::table('credit_requests')->insert($row(['kind' => 'gift'])), 'unknown kind');

        $requests = app(CreditRequests::class);
        $request = $requests->request($a, $person, 'award', 10, 'Programme award for testing.');
        $this->refused(fn () => DB::table('credit_requests')->where('id', $request->id)->update(['credits' => 1000]), 'amount changed');
        $this->refused(fn () => DB::table('credit_requests')->where('id', $request->id)->update(['status' => 'rejected', 'decided_by' => $a->id, 'decided_at' => now()]), 'decided by the requester');
        $this->refused(fn () => DB::table('credit_requests')->where('id', $request->id)->update(['status' => 'approved', 'decided_by' => $b->id, 'decided_at' => now()]), 'approved without a journal');
        $this->refused(fn () => DB::table('credit_requests')->where('id', $request->id)->update(['status' => 'cancelled', 'decided_by' => $b->id, 'decided_at' => now()]), 'cancelled by someone else');
        $this->refused(fn () => DB::table('credit_requests')->where('id', $request->id)->delete(), 'deleted');

        $approved = $requests->decide($b, $request->id, true, 'Matches the programme list.');
        $this->refused(fn () => DB::table('credit_requests')->where('id', $approved->id)->update(['status' => 'rejected']), 'decided twice');
        $this->refused(fn () => DB::table('credit_requests')->where('id', $approved->id)->update(['decision_note' => 'Changed afterwards.']), 'decision rewritten');

        // Deleting an account keeps the record and clears the link.
        app(AccountDeletionService::class)->delete($person->fresh());
        $this->assertNull(DB::table('credit_requests')->where('id', $approved->id)->value('user_id'));
    }
}
