<?php

namespace App\Modules\Payments\Console;

use App\Modules\Payments\Fulfilment\PaymentFulfilment;
use Illuminate\Console\Command;

/** Fulfils successful payments still waiting in the outbox (M4.4, D-120). */
class FulfilPayments extends Command
{
    protected $signature = 'ytp:payments-fulfil';

    protected $description = 'Deliver what successful payments bought, if not yet delivered (M4)';

    public function handle(PaymentFulfilment $fulfilment): int
    {
        $this->info('Fulfilled '.$fulfilment->sweep().' payment(s).');

        return self::SUCCESS;
    }
}
