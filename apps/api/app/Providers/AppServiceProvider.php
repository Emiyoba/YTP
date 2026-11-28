<?php

namespace App\Providers;

use App\Support\DatabaseSafety;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // Destructive database commands only on an approved test database (D-073).
        DatabaseSafety::apply($this->app);
        DatabaseSafety::register($this->app);

        // Module wiring lives in each module's service provider
        // (bootstrap/providers.php), e.g. App\Modules\Identity\IdentityServiceProvider.
    }
}
