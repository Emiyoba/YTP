<?php

namespace App\Modules\Payments\Console;

use App\Modules\Payments\Gateway\PaymentsUnavailable;
use App\Modules\Payments\Services\PaymentLedger;
use Illuminate\Console\Command;

/** Expires pending payments past their time, after one last verification (M4.2, F12). */
class ExpirePendingPayments extends Command
{
    protected $signature = 'ytp:expire-payments';

    protected $description = 'Verify once more, then expire pending payments past their expiry time (M4)';

    public function handle(): int
    {
        try {
            $count = app(PaymentLedger::class)->expireStale();
        } catch (PaymentsUnavailable) {
            $this->info('Payments are not configured; nothing to expire.');

            return self::SUCCESS;
        }
        $this->info("Expired {$count} payment(s).");

        return self::SUCCESS;
    }
}
