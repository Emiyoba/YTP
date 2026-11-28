<?php

namespace App\Modules\Talent;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

/** Talent module wiring (M2). */
class TalentServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        RateLimiter::for('talent-profile', fn (Request $r) => Limit::perMinute(30)->by('talent-profile:'.$r->user()?->id));
        RateLimiter::for('talent-privacy', fn (Request $r) => Limit::perMinute(10)->by('talent-privacy:'.$r->user()?->id));
    }
}
