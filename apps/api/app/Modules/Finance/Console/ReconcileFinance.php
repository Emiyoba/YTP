<?php

namespace App\Modules\Finance\Console;

use App\Modules\Finance\Services\Reconciliation;
use Illuminate\Console\Command;

/** Runs reconciliation and stores its findings (M4.5, D-121). Reads only; repairs nothing. */
class ReconcileFinance extends Command
{
    protected $signature = 'ytp:finance-reconcile';

    protected $description = 'Check payments, credits and refunds against each other and record findings (M4)';

    public function handle(Reconciliation $reconciliation): int
    {
        $run = $reconciliation->run();
        $this->info("Open findings: {$run->open_findings} (new {$run->new_findings}, cleared {$run->cleared_findings}).");

        return self::SUCCESS;
    }
}
