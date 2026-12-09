<?php

namespace App\Modules\Entitlements;

use App\Modules\Entitlements\Console\SendEntitlementNotices;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

/** M5a entitlements service, partner agreements and grants (M5A_PLAN, D-139). */
class EntitlementsServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([SendEntitlementNotices::class]);
        }
        RateLimiter::for('allowance-requests', fn (Request $r) => Limit::perHour(10)->by('allowance-requests:'.$r->user()?->id));
    }
}
