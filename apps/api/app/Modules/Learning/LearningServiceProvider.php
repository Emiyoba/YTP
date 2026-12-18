<?php

namespace App\Modules\Learning;

use App\Modules\Identity\Events\RolesChanged;
use App\Modules\Learning\Listeners\WithdrawTrainerWhenRoleRemoved;
use App\Modules\Learning\Models\LearningNoticePreference;
use App\Modules\Opportunities\Notifications\OpportunityNotice;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

/** M8 Learning Centre (M8_PLAN, M8_1_DESIGN, D-210, D-214). M8.2: providers, keys and categories. */
class LearningServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Event::listen(RolesChanged::class, WithdrawTrainerWhenRoleRemoved::class);
        RateLimiter::for('learning-writes', fn (Request $r) => Limit::perMinute(30)->by('learning-writes:'.$r->user()?->id));
        // M8.5 (design §9): the public catalogue, as `public-opportunities`.
        RateLimiter::for('public-learning', fn (Request $r) => Limit::perMinute(60)->by('public-learning:'.$r->ip()));
        // M8.6: marking items done can be quick work through a course.
        // M8.8 (L6, L16): public certificate checks.
        RateLimiter::for('certificate-verify', fn (Request $r) => Limit::perMinute(30)->by('certificate-verify:'.$r->ip()));
        // M8.9 (S16): inviting to cohorts per member, joining by link per account.
        RateLimiter::for('cohort-invites', fn (Request $r) => Limit::perMinute(10)->by('cohort-invites:'.$r->user()?->id));
        RateLimiter::for('cohort-join', fn (Request $r) => Limit::perMinute(10)->by('cohort-join:'.$r->user()?->id));
        RateLimiter::for('learning-progress', fn (Request $r) => Limit::perMinute(120)->by('learning-progress:'.$r->user()?->id));
        // M8.10 (N16): reports and appeals, per account (the daily limit of 10 reports is checked by the service).
        RateLimiter::for('learning-reports', fn (Request $r) => Limit::perMinute(10)->by('learning-reports:'.$r->user()?->id));
        // M8.10 (N2, N3): learning emails follow the person's choices; the list always keeps the notice.
        OpportunityNotice::$channelFilters['learning'] = LearningNoticePreference::channelsFor(...);
        if ($this->app->runningInConsole()) {
            $this->commands([Console\ExpireEnrolments::class]);
        }
    }
}
