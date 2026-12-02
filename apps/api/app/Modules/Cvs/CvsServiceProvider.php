<?php

namespace App\Modules\Cvs;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

/** CVs (M2 Stage 7, D-094): the download rate limit (PDFs are rendered on demand). */
class CvsServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        RateLimiter::for('cv-downloads', fn (Request $r) => Limit::perMinute(20)->by('cv-downloads:'.$r->user()?->id));
    }
}
