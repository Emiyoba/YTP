<?php

namespace App\Modules\Credits;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

/** M4.3 credits (M4_PLAN, D-115): rate limits. */
class CreditsServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        RateLimiter::for('credits-read', fn (Request $r) => Limit::perMinute(60)->by('credits-read:'.$r->user()?->id));
    }
}
