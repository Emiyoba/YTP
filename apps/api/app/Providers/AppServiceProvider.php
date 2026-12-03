<?php

namespace App\Providers;

use App\Support\DatabaseSafety;
use Illuminate\Support\Facades\URL;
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

        // Links the API hands out (logos, signed downloads) always use the public address in
        // APP_URL. Without this they take the host of the request, and the web app's server-side
        // calls arrive through the internal name "nginx", which browsers cannot reach.
        $root = (string) config('app.url');
        if ($root !== '') {
            URL::forceRootUrl($root);
            if (str_starts_with($root, 'https://')) {
                URL::forceScheme('https');
            }
        }

        // Module wiring lives in each module's service provider
        // (bootstrap/providers.php), e.g. App\Modules\Identity\IdentityServiceProvider.
    }
}
