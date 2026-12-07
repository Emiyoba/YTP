<?php

namespace App\Modules\Payments\Jobs;

use App\Modules\Payments\Fulfilment\PaymentFulfilment;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** Fulfils one successful payment soon after it is recorded (M4.4, D-120). The sweep retries failures. */
class FulfilPayment implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public function __construct(public readonly string $outboxId) {}

    public function handle(PaymentFulfilment $fulfilment): void
    {
        $fulfilment->process($this->outboxId);
    }
}
