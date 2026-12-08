<?php

namespace App\Modules\Opportunities;

use App\Modules\Opportunities\Console\AnonymiseApplications;
use App\Modules\Opportunities\Console\ClosePastPostings;
use App\Modules\Opportunities\Console\ExpireOrganisationVerifications;
use App\Modules\Opportunities\Console\MatchOpportunities;
use App\Modules\Opportunities\Console\SendApplicationEmails;
use App\Modules\Opportunities\Console\SendJobAlerts;
use App\Modules\Opportunities\Console\SendOpportunityReminders;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

/** M3 Jobs and Internships (D-102): rate limits. */
class OpportunitiesServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([ExpireOrganisationVerifications::class, ClosePastPostings::class, AnonymiseApplications::class, SendOpportunityReminders::class, SendJobAlerts::class, MatchOpportunities::class, SendApplicationEmails::class]);
        }

        RateLimiter::for('employer-writes', fn (Request $r) => Limit::perMinute(30)->by('employer-writes:'.$r->user()?->id));
        RateLimiter::for('employer-invitations', fn (Request $r) => Limit::perHour(30)->by('employer-invitations:'.$r->user()?->id));
        RateLimiter::for('public-images', fn (Request $r) => Limit::perMinute(120)->by('public-images:'.$r->ip()));
        // M3.2: the staff verification queue, and evidence files opened by owners and reviewers.
        RateLimiter::for('organisation-review', fn (Request $r) => Limit::perMinute(60)->by('organisation-review:'.$r->user()?->id));
        // M3.6: reports, per person.
        RateLimiter::for('opportunity-reports', fn (Request $r) => Limit::perHour(10)->by('opportunity-reports:'.$r->user()?->id));
        // M3.5: sending applications.
        RateLimiter::for('applications', fn (Request $r) => Limit::perHour(20)->by('applications:'.$r->user()?->id));
        // M3.4: public browsing, per address.
        RateLimiter::for('public-opportunities', fn (Request $r) => Limit::perMinute(60)->by('public-opportunities:'.$r->ip()));
        // M3.7: talent search and profile openings, per person.
        RateLimiter::for('talent-search', fn (Request $r) => Limit::perMinute(60)->by('talent-search:'.$r->user()?->id));
        // M3.8: the notification lists, per person.
        RateLimiter::for('notifications', fn (Request $r) => Limit::perMinute(60)->by('notifications:'.$r->user()?->id));
        // M3.10.4: the header's unread count, refreshed every 60 seconds in each open tab.
        RateLimiter::for('notifications-count', fn (Request $r) => Limit::perMinute(30)->by('notifications-count:'.$r->user()?->id));
        RateLimiter::for('organisation-evidence', fn (Request $r) => Limit::perMinute(30)->by('organisation-evidence:'.$r->user()?->id));
    }
}
