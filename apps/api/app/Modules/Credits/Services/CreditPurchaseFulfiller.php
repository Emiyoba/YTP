<?php

namespace App\Modules\Credits\Services;

use App\Modules\Credits\Models\CreditJournal;
use App\Modules\Payments\Fulfilment\PaymentFulfiller;
use App\Modules\Payments\Models\Payment;
use App\Modules\Payments\Models\PaymentRefund;
use RuntimeException;

/**
 * Issues the credits a successful credit purchase bought, once, and takes them back after a refund
 * or provider reversal as far as the balance allows (M4.4, D-120; F5).
 */
class CreditPurchaseFulfiller implements PaymentFulfiller
{
    public function __construct(private readonly CreditLedger $ledger) {}

    public function fulfil(Payment $payment): string
    {
        $user = $payment->user;
        if ($user === null) {
            return 'owner_deleted';
        }
        if (PaymentRefund::where('payment_id', $payment->id)->whereIn('status', [PaymentRefund::PENDING, PaymentRefund::SUCCEEDED])->exists()) {
            return 'refunded_before_fulfilment';
        }
        $credits = (int) ($payment->details['credits'] ?? 0);
        if ($credits <= 0) {
            throw new RuntimeException('The payment does not say how many credits it bought.');
        }
        $name = (string) ($payment->details['package_name'] ?? 'credits');
        $this->ledger->purchase($user, $credits, "Bought {$name} ({$payment->reference})", $payment->id, 'purchase:'.$payment->id);

        return 'credits_issued';
    }

    public function takeBack(Payment $payment, string $reason, string $key): array
    {
        $purchase = CreditJournal::where('type', CreditJournal::PURCHASE)->where('source_type', 'payment')->where('source_id', $payment->id)->first();
        if ($purchase === null) {
            return ['journal_id' => null, 'reversed' => 0, 'shortfall' => 0];
        }
        $result = $this->ledger->reverse($purchase, "{$reason} ({$payment->reference})", $key, upToBalance: true);

        return ['journal_id' => $result['journal']?->id, 'reversed' => $result['reversed'], 'shortfall' => $result['shortfall']];
    }
}
