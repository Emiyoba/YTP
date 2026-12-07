<?php

namespace App\Modules\Finance;

use App\Modules\Finance\Console\ReconcileFinance;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

/** M4.5 finance administration and reconciliation (M4_PLAN, D-115, D-121). */
class FinanceServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([ReconcileFinance::class]);
        }
        RateLimiter::for('finance', fn (Request $r) => Limit::perMinute(120)->by('finance:'.$r->user()?->id));
        RateLimiter::for('finance-reconcile', fn (Request $r) => Limit::perMinute(5)->by('finance-reconcile:'.$r->user()?->id));
    }
}
