<?php

namespace App\Modules\Mentorship;

use App\Models\User;
use App\Modules\Identity\Events\RolesChanged;
use App\Modules\Mentorship\Console\ExpireAffiliationInvitations;
use App\Modules\Mentorship\Console\ExpireMentorshipRequests;
use App\Modules\Mentorship\Console\MentorshipMonitoringTick;
use App\Modules\Mentorship\Console\MentorshipProgrammesTick;
use App\Modules\Mentorship\Console\MentorshipReminders;
use App\Modules\Mentorship\Console\MentorshipSessionTick;
use App\Modules\Mentorship\Listeners\PauseProfileWhenMentorRoleRemoved;
use App\Modules\Mentorship\Listeners\RecordMentorshipNoticeFailure;
use App\Modules\Mentorship\Models\MentorshipNoticePreference;
use App\Modules\Opportunities\Notifications\OpportunityNotice;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

/** M7 Mentorship (M7_PLAN, M7_1_DESIGN, D-145, D-146). M7.2: mentor profiles; M7.3: organisations; M7.4: discovery and requests; M7.8a: notices. */
class MentorshipServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Event::listen(RolesChanged::class, PauseProfileWhenMentorRoleRemoved::class);
        // M7.8a (Q3, Q6): mentorship email preferences, and failed mentorship emails recorded.
        OpportunityNotice::$channelFilters['mentorship'] = MentorshipNoticePreference::channelsFor(...);
        Event::listen(JobFailed::class, RecordMentorshipNoticeFailure::class);
        // M7.9a (T5): the safeguarding queue is open to safeguarding officers and moderators alike.
        Gate::define('mentorship.safety', fn (User $user) => $user->hasPermission('mentorship.safeguarding') || $user->hasPermission('mentorship.moderate'));
        if ($this->app->runningInConsole()) {
            $this->commands([ExpireAffiliationInvitations::class, ExpireMentorshipRequests::class, MentorshipSessionTick::class, MentorshipProgrammesTick::class,
                MentorshipReminders::class, MentorshipMonitoringTick::class]);
        }
        RateLimiter::for('mentorship-writes', fn (Request $r) => Limit::perMinute(30)->by('mentorship-writes:'.$r->user()?->id));
        // M7.6a (N4): at most 20 mentorship uploads a day per person.
        RateLimiter::for('mentorship-uploads', fn (Request $r) => Limit::perDay(20)->by('mentorship-uploads:'.$r->user()?->id)
            ->response(fn () => response()->json(['message' => 'You have added 20 files or links today. Try again tomorrow.'], 429)));
    }
}
