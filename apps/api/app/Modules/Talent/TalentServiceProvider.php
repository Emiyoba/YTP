<?php

namespace App\Modules\Talent;

use App\Modules\Talent\Moderation\Console\ModerationKeyHealth;
use App\Modules\Talent\Moderation\Console\RekeyModerationExceptions;
use App\Modules\Talent\Moderation\Console\ReleaseOverdueIdentityNotices;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

/** Talent module wiring (M2). */
class TalentServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([RekeyModerationExceptions::class, ModerationKeyHealth::class, ReleaseOverdueIdentityNotices::class]);
        }

        RateLimiter::for('talent-profile', fn (Request $r) => Limit::perMinute(30)->by('talent-profile:'.$r->user()?->id));
        RateLimiter::for('talent-privacy', fn (Request $r) => Limit::perMinute(10)->by('talent-privacy:'.$r->user()?->id));
        RateLimiter::for('data-export', fn (Request $r) => Limit::perHour(5)->by('data-export:'.$r->user()?->id));
        // Checkpoint 4.3 moderation actions (content.moderate holders).
        RateLimiter::for('moderation', fn (Request $r) => Limit::perMinute(30)->by('moderation:'.$r->user()?->id));
        RateLimiter::for('catalogue-admin', fn (Request $r) => Limit::perMinute(60)->by('catalogue-admin:'.$r->user()?->id));
        // Skill search as the user types (debounced in the browser), Stage 4.1.
        RateLimiter::for('reference-search', fn (Request $r) => Limit::perMinute(60)->by('reference-search:'.($r->user()?->id ?: $r->ip())));
    }
}
