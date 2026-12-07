<?php

namespace App\Modules\Credits;

use App\Modules\Credits\Console\CreateTestCreditPackages;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

/** M4.3–M4.4 credits (M4_PLAN, D-115): rate limits and commands. */
class CreditsServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([CreateTestCreditPackages::class]);
        }
        RateLimiter::for('credits-read', fn (Request $r) => Limit::perMinute(60)->by('credits-read:'.$r->user()?->id));
        RateLimiter::for('credit-purchases', fn (Request $r) => Limit::perMinute(10)->by('credit-purchases:'.$r->user()?->id));
    }
}
