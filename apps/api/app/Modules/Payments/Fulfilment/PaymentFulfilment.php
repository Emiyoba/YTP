<?php

namespace App\Modules\Payments\Fulfilment;

use App\Modules\Payments\Jobs\FulfilPayment;
use App\Modules\Payments\Models\Payment;
use App\Modules\Payments\Models\PaymentEvent;
use App\Modules\Payments\Models\PaymentOutbox;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

/**
 * Processes the payment outbox (M4.4, D-120): each successful payment is handed to the fulfiller
 * for its purpose. The fulfiller is idempotent, so a crash between delivering and marking the row
 * only means the next attempt delivers nothing more. Failures are recorded and retried by the
 * sweep (`ytp:payments-fulfil`), and anything left behind is found by reconciliation (M4.5).
 */
class PaymentFulfilment
{
    public function fulfiller(string $purpose): PaymentFulfiller
    {
        $class = config("payments.fulfillers.{$purpose}") ?? throw new RuntimeException("No fulfiller for [{$purpose}].");

        return app($class);
    }

    /** @return string|null the outcome, or null if the row was already processed or failed this time */
    public function process(string $outboxId): ?string
    {
        $row = PaymentOutbox::with('payment')->find($outboxId);
        if ($row === null || $row->processed_at !== null) {
            return null;
        }
        try {
            $outcome = $this->fulfiller($row->payment->purpose)->fulfil($row->payment);
        } catch (Throwable $e) {
            PaymentOutbox::whereKey($row->id)->whereNull('processed_at')->update([
                'attempts' => DB::raw('attempts + 1'),
                'last_error' => substr(class_basename($e).': '.$e->getMessage(), 0, 200),
            ]);

            return null;
        }

        return DB::transaction(function () use ($row, $outcome) {
            $locked = PaymentOutbox::whereKey($row->id)->lockForUpdate()->first();
            if ($locked->processed_at !== null) {
                return null;
            }
            $locked->forceFill(['attempts' => $locked->attempts + 1, 'outcome' => $outcome, 'processed_at' => now(), 'last_error' => null])->save();
            PaymentEvent::create(['payment_id' => $row->payment_id, 'type' => PaymentEvent::FULFILLED, 'provider' => $row->payment->provider, 'data' => ['outcome' => $outcome]]);

            return $outcome;
        });
    }

    /** Processes every waiting row (the sweep). */
    public function sweep(int $limit = 200): int
    {
        $done = 0;
        foreach (PaymentOutbox::whereNull('processed_at')->orderBy('created_at')->limit($limit)->pluck('id') as $id) {
            $done += (int) ($this->process($id) !== null);
        }

        return $done;
    }

    /** Writes the outbox row; called inside the transaction that records the success. */
    public static function enqueue(Payment $payment): void
    {
        $row = PaymentOutbox::create(['payment_id' => $payment->id]);
        DB::afterCommit(fn () => dispatch(new FulfilPayment($row->id)));
    }
}
