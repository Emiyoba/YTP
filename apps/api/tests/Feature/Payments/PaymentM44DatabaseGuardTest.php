<?php

namespace Tests\Feature\Payments;

use App\Models\User;
use App\Modules\Credits\Models\CreditPackage;
use App\Modules\Payments\Models\Payment;
use App\Modules\Payments\Models\PaymentRefund;
use App\Modules\Payments\Services\PaymentLedger;
use App\Modules\Payments\Services\PaymentRefunds;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Identity\IdentityTestCase;

/** M4.4 database guards (migration 400300): they hold even if the application is bypassed. */
class PaymentM44DatabaseGuardTest extends IdentityTestCase
{
    private User $person;

    protected function setUp(): void
    {
        parent::setUp();
        Artisan::call('ytp:credit-packages-test');
        $this->person = $this->user('youth');
    }

    private function refused(callable $statement, string $why): void
    {
        try {
            DB::transaction($statement);
            $this->fail("Accepted: {$why}");
        } catch (QueryException) {
            $this->addToAssertionCount(1);
        }
    }

    private function payment(string $scenario = 'succeed'): Payment
    {
        $id = $this->actingAs($this->person)->postJson('/api/v1/me/credits/purchases', [
            'package' => 'test-50', 'country' => 'ZM', 'accept_terms' => true, 'idempotency_key' => Str::random(24), 'scenario' => $scenario,
        ])->json('data.id');

        return app(PaymentLedger::class)->verify(Payment::findOrFail($id));
    }

    public function test_prices_are_never_edited_or_deleted_and_one_is_current_per_currency(): void
    {
        $price = CreditPackage::where('code', 'test-50')->first()->currentPrice('ZMW');
        $this->refused(fn () => DB::table('credit_package_prices')->where('id', $price->id)->update(['amount' => 1]), 'price edited');
        $this->refused(fn () => DB::table('credit_package_prices')->where('id', $price->id)->delete(), 'price deleted');
        $this->refused(fn () => DB::table('credit_package_prices')->insert(['id' => (string) Str::uuid(), 'package_id' => $price->package_id, 'currency' => 'ZMW', 'amount' => 7000]), 'two current prices');
        $this->refused(fn () => DB::table('credit_package_prices')->insert(['id' => (string) Str::uuid(), 'package_id' => $price->package_id, 'currency' => 'EUR', 'amount' => 7000, 'valid_until' => now()]), 'unknown currency');
        $this->refused(fn () => DB::table('credit_package_prices')->insert(['id' => (string) Str::uuid(), 'package_id' => $price->package_id, 'currency' => 'USD', 'amount' => 0, 'valid_until' => now()]), 'zero price');
        $this->refused(fn () => DB::table('credit_packages')->insert(['id' => (string) Str::uuid(), 'code' => 'bad', 'name' => 'Bad', 'credits' => 0]), 'package without credits');

        DB::table('credit_package_prices')->where('id', $price->id)->update(['valid_until' => now()]);
        $this->refused(fn () => DB::table('credit_package_prices')->where('id', $price->id)->update(['valid_until' => now()->addDay()]), 'ended twice');
    }

    public function test_only_a_successful_payment_enters_the_outbox_and_a_processed_row_never_changes(): void
    {
        $failed = $this->payment('fail');
        $this->refused(fn () => DB::table('payment_outbox')->insert(['id' => (string) Str::uuid(), 'payment_id' => $failed->id]), 'failed payment fulfilled');

        $paid = $this->payment();
        $row = DB::table('payment_outbox')->where('payment_id', $paid->id)->first();
        $this->assertNotNull($row->processed_at);
        $this->refused(fn () => DB::table('payment_outbox')->where('id', $row->id)->update(['processed_at' => null]), 'processed row reopened');
        $this->refused(fn () => DB::table('payment_outbox')->where('id', $row->id)->delete(), 'row deleted');
        $this->refused(fn () => DB::table('payment_outbox')->insert(['id' => (string) Str::uuid(), 'payment_id' => $paid->id]), 'fulfilled twice');
    }

    public function test_refund_records_hold_their_rules(): void
    {
        $paid = $this->payment();
        $requester = $this->user('youth');
        $base = fn (array $extra = []) => $extra + ['id' => (string) Str::uuid(), 'payment_id' => $paid->id, 'kind' => 'error_refund', 'reason' => 'double_charge', 'note' => 'Charged twice for one order.', 'amount' => 5000, 'currency' => 'ZMW', 'status' => 'requested', 'requested_by' => $requester->id, 'created_at' => now(), 'updated_at' => now()];

        $this->refused(fn () => DB::table('payment_refunds')->insert($base(['amount' => 5001])), 'more than paid');
        $this->refused(fn () => DB::table('payment_refunds')->insert($base(['currency' => 'USD'])), 'other currency');
        $this->refused(fn () => DB::table('payment_refunds')->insert($base(['reason' => 'chargeback'])), 'error refund as chargeback');
        $this->refused(fn () => DB::table('payment_refunds')->insert($base(['reason' => 'changed_mind'])), 'unknown reason');
        $this->refused(fn () => DB::table('payment_refunds')->insert($base(['status' => 'pending', 'decided_at' => now()])), 'error refund starting approved');
        $this->refused(fn () => DB::table('payment_refunds')->insert($base(['note' => 'short'])), 'no real note');
        $this->refused(fn () => DB::table('payment_refunds')->insert($base(['payment_id' => $this->payment('fail')->id])), 'failed payment');

        $refunds = app(PaymentRefunds::class);
        $refund = $refunds->request($paid, 'double_charge', 'Charged twice for one order.', $requester);
        $this->refused(fn () => DB::table('payment_refunds')->insert($base()), 'two refunds for the whole payment');
        $this->refused(fn () => DB::table('payment_refunds')->where('id', $refund->id)->update(['amount' => 100]), 'amount changed');
        $this->refused(fn () => DB::table('payment_refunds')->where('id', $refund->id)->update(['status' => 'succeeded', 'settled_at' => now(), 'decided_at' => now()]), 'skipped approval');
        $this->refused(fn () => DB::table('payment_refunds')->where('id', $refund->id)->update(['status' => 'pending', 'decided_by' => $requester->id, 'decided_at' => now()]), 'approved own request');
        $this->refused(fn () => DB::table('payment_refunds')->where('id', $refund->id)->delete(), 'deleted');

        $refund = $refunds->decide($refund, $this->user('youth'), true);
        $this->assertSame(PaymentRefund::SUCCEEDED, $refund->status);
        $this->refused(fn () => DB::table('payment_refunds')->where('id', $refund->id)->update(['status' => 'failed']), 'settled refund moved');
        $this->refused(fn () => DB::table('payment_refunds')->where('id', $refund->id)->update(['credits_shortfall' => 99]), 'credit result rewritten');
        $this->refused(fn () => DB::table('payment_refunds')->where('id', $refund->id)->update(['provider_refund_reference' => 'X']), 'settled refund edited');
    }
}
