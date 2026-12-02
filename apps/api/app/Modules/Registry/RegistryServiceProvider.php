<?php

namespace App\Modules\Registry;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

/** Registry access (M2 Stage 8, D-098): per-staff rate limits. */
class RegistryServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        RateLimiter::for('registry-search', fn (Request $r) => Limit::perMinute(30)->by('registry-search:'.$r->user()?->id));
        RateLimiter::for('registry-profile', fn (Request $r) => Limit::perMinute(60)->by('registry-profile:'.$r->user()?->id));
        RateLimiter::for('registry-document', fn (Request $r) => Limit::perMinute(10)->by('registry-document:'.$r->user()?->id));
    }
}
