<?php

namespace App\Modules\Opportunities;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

/** M3 Jobs and Internships (D-102): rate limits. */
class OpportunitiesServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        RateLimiter::for('employer-writes', fn (Request $r) => Limit::perMinute(30)->by('employer-writes:'.$r->user()?->id));
        RateLimiter::for('employer-invitations', fn (Request $r) => Limit::perHour(30)->by('employer-invitations:'.$r->user()?->id));
        RateLimiter::for('public-images', fn (Request $r) => Limit::perMinute(120)->by('public-images:'.$r->ip()));
    }
}
