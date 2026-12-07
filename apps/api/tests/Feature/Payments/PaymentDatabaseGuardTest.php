<?php

namespace Tests\Feature\Payments;

use App\Models\User;
use App\Modules\Identity\Services\AccountDeletionService;
use App\Modules\Payments\Models\Payment;
use App\Modules\Payments\Models\PaymentEvent;
use App\Modules\Payments\Services\PaymentLedger;
use App\Modules\Payments\Support\Money;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Identity\IdentityTestCase;

/** M4.2 database guards (migration 400100): they hold even if the application is bypassed. */
class PaymentDatabaseGuardTest extends IdentityTestCase
{
    private User $person;

    protected function setUp(): void
    {
        parent::setUp();
        $this->person = $this->user('youth');
    }

    private function row(array $extra = []): array
    {
        return $extra + [
            'id' => (string) Str::uuid(), 'user_id' => $this->person->id, 'reference' => 'YTP-PAY-2026-'.str_pad((string) random_int(1, 999999), 6, '0', STR_PAD_LEFT),
            'purpose' => 'credit_purchase', 'amount' => 5000, 'currency' => 'ZMW', 'provider' => 'fake', 'status' => 'pending',
            'idempotency_key' => Str::random(20), 'details' => '{}', 'expires_at' => now()->addMinutes(30), 'created_at' => now(), 'updated_at' => now(),
        ];
    }

    private function refused(callable $statement, string $why): void
    {
        try {
            DB::transaction(fn () => $statement());
            $this->fail("Accepted: {$why}");
        } catch (QueryException) {
            $this->addToAssertionCount(1);
        }
    }

    public function test_new_payments_must_be_pending_valid_and_owned(): void
    {
        $this->refused(fn () => DB::table('payments')->insert($this->row(['status' => 'succeeded', 'succeeded_at' => now()])), 'starts succeeded');
        $this->refused(fn () => DB::table('payments')->insert($this->row(['user_id' => null])), 'no owner');
        $this->refused(fn () => DB::table('payments')->insert($this->row(['amount' => 0])), 'zero');
        $this->refused(fn () => DB::table('payments')->insert($this->row(['amount' => -100])), 'negative');
        $this->refused(fn () => DB::table('payments')->insert($this->row(['currency' => 'EUR'])), 'currency');
        $this->refused(fn () => DB::table('payments')->insert($this->row(['purpose' => 'subscription'])), 'purpose');
        $this->refused(fn () => DB::table('payments')->insert($this->row(['reference' => 'PAY-1'])), 'reference format');
        $this->refused(fn () => DB::table('payments')->insert($this->row(['flagged_at' => now(), 'flag_reason' => 'x'])), 'starts flagged');
        $row = $this->row(['idempotency_key' => 'same-key-001']);
        DB::table('payments')->insert($row);
        $this->refused(fn () => DB::table('payments')->insert($this->row(['idempotency_key' => 'same-key-001'])), 'same key twice');
        $this->refused(fn () => DB::table('payments')->insert($this->row(['reference' => $row['reference']])), 'same reference twice');
    }

    public function test_details_never_change_and_only_pending_moves_once(): void
    {
        $row = $this->row();
        DB::table('payments')->insert($row);
        $q = fn () => DB::table('payments')->where('id', $row['id']);

        foreach (['amount' => 1, 'currency' => 'USD', 'reference' => 'YTP-PAY-2026-000001', 'purpose' => 'credit_purchase2', 'details' => '{"x":1}', 'idempotency_key' => 'another-key-1', 'user_id' => $this->user('youth')->id] as $column => $value) {
            $this->refused(fn () => $q()->update([$column => $value]), $column);
        }
        $q()->update(['provider_reference' => 'FAKE-1']);
        $this->refused(fn () => $q()->update(['provider_reference' => 'FAKE-2']), 'provider reference twice');
        $this->refused(fn () => $q()->update(['status' => 'succeeded']), 'success without its time');

        $q()->update(['status' => 'succeeded', 'succeeded_at' => now()]);
        $this->refused(fn () => $q()->update(['status' => 'pending', 'succeeded_at' => null]), 'back to pending');
        $this->refused(fn () => $q()->update(['status' => 'failed', 'succeeded_at' => null, 'failed_at' => now()]), 'final to final');
        $this->refused(fn () => $q()->update(['error_code' => 'x']), 'a final payment changes');
        $this->refused(fn () => $q()->update(['flagged_at' => now(), 'flag_reason' => 'x']), 'a final payment is flagged');
        $this->refused(fn () => $q()->delete(), 'deleted');
    }

    public function test_a_flag_stays(): void
    {
        $row = $this->row();
        DB::table('payments')->insert($row);
        DB::table('payments')->where('id', $row['id'])->update(['flagged_at' => now(), 'flag_reason' => 'amount_mismatch']);
        $this->refused(fn () => DB::table('payments')->where('id', $row['id'])->update(['flagged_at' => null, 'flag_reason' => null]), 'unflagged');
        $this->refused(fn () => DB::table('payments')->where('id', $row['id'])->update(['flag_reason' => 'other']), 'reason changed');
    }

    public function test_history_is_append_only(): void
    {
        $row = $this->row();
        DB::table('payments')->insert($row);
        $id = (string) Str::uuid();
        DB::table('payment_events')->insert(['id' => $id, 'payment_id' => $row['id'], 'type' => 'initiated', 'provider' => 'fake', 'data' => '{}', 'actor_id' => $this->person->id]);

        $this->refused(fn () => DB::table('payment_events')->where('id', $id)->update(['type' => 'callback']), 'changed');
        $this->refused(fn () => DB::table('payment_events')->where('id', $id)->delete(), 'deleted');
        $this->refused(fn () => DB::table('payment_events')->insert(['id' => (string) Str::uuid(), 'payment_id' => $row['id'], 'type' => 'status_changed', 'provider' => 'fake', 'data' => '{}']), 'status change without a status');
        $this->refused(fn () => DB::table('payment_events')->insert(['id' => (string) Str::uuid(), 'payment_id' => $row['id'], 'type' => 'paid', 'provider' => 'fake', 'data' => '{}']), 'unknown type');
        DB::table('payment_events')->insert(['id' => (string) Str::uuid(), 'payment_id' => $row['id'], 'type' => 'callback', 'provider' => 'fake', 'provider_event_id' => 'evt_1', 'data' => '{}']);
        $this->refused(fn () => DB::table('payment_events')->insert(['id' => (string) Str::uuid(), 'payment_id' => $row['id'], 'type' => 'callback', 'provider' => 'fake', 'provider_event_id' => 'evt_1', 'data' => '{}']), 'same provider event twice');
    }

    public function test_deleting_the_account_keeps_the_financial_record_without_the_person(): void
    {
        $payment = app(PaymentLedger::class)->start($this->person, Payment::CREDIT_PURCHASE, new Money(5000, 'ZMW'), 'deletion-key-1', [], ['scenario' => 'succeed']);
        app(PaymentLedger::class)->verify($payment, $this->person->id);

        app(AccountDeletionService::class)->delete($this->person->fresh());

        $kept = Payment::find($payment->id);
        $this->assertNotNull($kept);
        $this->assertNull($kept->user_id);
        $this->assertSame('succeeded', $kept->status->value);
        $this->assertSame(5000, $kept->amount);
        $this->assertSame(0, PaymentEvent::where('payment_id', $payment->id)->whereNotNull('actor_id')->count());
        $this->assertSame(4, PaymentEvent::where('payment_id', $payment->id)->count());
    }
}
