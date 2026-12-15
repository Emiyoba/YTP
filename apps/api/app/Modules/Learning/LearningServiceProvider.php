<?php

namespace App\Modules\Learning;

use App\Modules\Identity\Events\RolesChanged;
use App\Modules\Learning\Listeners\WithdrawTrainerWhenRoleRemoved;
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
    }
}
