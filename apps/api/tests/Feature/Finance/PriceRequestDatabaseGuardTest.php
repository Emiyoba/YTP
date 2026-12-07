<?php

namespace Tests\Feature\Finance;

use App\Modules\Credits\Models\CreditPackage;
use App\Modules\Finance\Services\PriceRequests;
use App\Modules\Identity\Services\AccountDeletionService;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Identity\IdentityTestCase;

/** M4.8 price request and package guards (migration 400500): they hold even if the application is bypassed. */
class PriceRequestDatabaseGuardTest extends IdentityTestCase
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

    public function test_price_requests_hold_their_rules(): void
    {
        Artisan::call('ytp:credit-packages-test');
        $package = CreditPackage::where('code', 'test-50')->sole();
        $a = $this->user('finance_officer');
        $b = $this->user('finance_officer');
        $new = fn (array $extra = []) => $extra + ['id' => (string) Str::uuid(), 'kind' => 'new_package', 'code' => 'pack-10', 'name' => 'Pack of ten', 'credits' => 10,
            'zmw_amount' => 1000, 'usd_amount' => 100, 'note' => 'Price list approved by the owner.', 'status' => 'requested', 'requested_by' => $a->id, 'created_at' => now(), 'updated_at' => now()];
        $change = fn (array $extra = []) => $extra + ['id' => (string) Str::uuid(), 'kind' => 'change', 'package_id' => $package->id, 'zmw_amount' => 6000,
            'note' => 'Price list approved by the owner.', 'status' => 'requested', 'requested_by' => $a->id, 'created_at' => now(), 'updated_at' => now()];

        $this->refused(fn () => DB::table('credit_price_requests')->insert($new(['usd_amount' => null])), 'new package without a dollar price');
        $this->refused(fn () => DB::table('credit_price_requests')->insert($new(['zmw_amount' => 0])), 'zero price');
        $this->refused(fn () => DB::table('credit_price_requests')->insert($new(['zmw_amount' => 10000001])), 'above the ceiling');
        $this->refused(fn () => DB::table('credit_price_requests')->insert($new(['credits' => 0])), 'no credits');
        $this->refused(fn () => DB::table('credit_price_requests')->insert($new(['code' => 'Bad Code'])), 'bad code');
        $this->refused(fn () => DB::table('credit_price_requests')->insert($new(['note' => 'short'])), 'no real note');
        $this->refused(fn () => DB::table('credit_price_requests')->insert($new(['status' => 'approved', 'decided_at' => now()])), 'starts approved');
        $this->refused(fn () => DB::table('credit_price_requests')->insert($new(['requested_by' => null])), 'by nobody');
        $this->refused(fn () => DB::table('credit_price_requests')->insert($change(['credits' => 500])), 'change of credits');
        $this->refused(fn () => DB::table('credit_price_requests')->insert($change(['zmw_amount' => null])), 'change of nothing');
        $this->refused(fn () => DB::table('credit_price_requests')->insert($change(['kind' => 'discount'])), 'unknown kind');

        $requests = app(PriceRequests::class);
        $request = $requests->requestChange($a, $package, ['zmw_amount' => 6000], 'Price list approved by the owner.');
        $this->refused(fn () => DB::table('credit_price_requests')->where('id', $request->id)->update(['zmw_amount' => 9000]), 'amount changed');
        $this->refused(fn () => DB::table('credit_price_requests')->where('id', $request->id)->update(['base_zmw_price_id' => null]), 'base changed');
        $this->refused(fn () => DB::table('credit_price_requests')->where('id', $request->id)->update(['status' => 'rejected', 'decided_by' => $a->id, 'decided_at' => now()]), 'decided by the requester');
        $this->refused(fn () => DB::table('credit_price_requests')->where('id', $request->id)->update(['status' => 'approved', 'decided_by' => $b->id, 'decided_at' => now()]), 'approved without a new price');
        $this->refused(fn () => DB::table('credit_price_requests')->where('id', $request->id)->update(['status' => 'cancelled', 'decided_by' => $b->id, 'decided_at' => now()]), 'cancelled by someone else');
        $this->refused(fn () => DB::table('credit_price_requests')->where('id', $request->id)->delete(), 'deleted');

        $approved = $requests->decide($b, $request->id, true, 'Checked against the price list.');
        $this->assertNotNull($approved->new_zmw_price_id);
        $this->refused(fn () => DB::table('credit_price_requests')->where('id', $approved->id)->update(['status' => 'rejected']), 'decided twice');
        $this->refused(fn () => DB::table('credit_price_requests')->where('id', $approved->id)->update(['decision_note' => 'Changed afterwards.']), 'decision rewritten');
        $this->refused(fn () => DB::table('credit_price_requests')->where('id', $approved->id)->update(['package_id' => CreditPackage::where('code', 'test-120')->value('id')]), 'package changed');

        // Deleting an account keeps the record and clears the link.
        app(AccountDeletionService::class)->delete($a->fresh());
        $this->assertNull(DB::table('credit_price_requests')->where('id', $approved->id)->value('requested_by'));
    }

    public function test_a_packages_code_and_credits_never_change_and_packages_are_never_deleted(): void
    {
        Artisan::call('ytp:credit-packages-test');
        $id = CreditPackage::where('code', 'test-50')->value('id');
        $this->refused(fn () => DB::table('credit_packages')->where('id', $id)->update(['credits' => 500]), 'credits changed');
        $this->refused(fn () => DB::table('credit_packages')->where('id', $id)->update(['code' => 'test-500']), 'code changed');
        $this->refused(fn () => DB::table('credit_packages')->where('id', $id)->delete(), 'deleted');

        DB::table('credit_packages')->where('id', $id)->update(['name' => 'Renamed pack', 'active' => false]);
        $this->assertSame('Renamed pack', DB::table('credit_packages')->where('id', $id)->value('name'));
    }
}
