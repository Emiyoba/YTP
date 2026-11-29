<?php

namespace App\Modules\Identity;

use App\Models\User;
use App\Modules\Identity\Console\CreateSuperAdmin;
use App\Modules\Identity\Console\DeleteE2EAccounts;
use App\Modules\Identity\Http\Middleware\EnsureAccountIsActive;
use App\Modules\Identity\Policies\UserPolicy;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

/**
 * Identity module wiring: permissions as gates, rate limits, password rules
 * and links in authentication emails (which point at the web app).
 */
class IdentityServiceProvider extends ServiceProvider
{
    public function boot(Router $router): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([CreateSuperAdmin::class, DeleteE2EAccounts::class]);
        }

        $router->aliasMiddleware('active', EnsureAccountIsActive::class);

        $this->registerGates();
        $this->registerRateLimits();
        $this->configurePasswords();
        $this->configureEmailLinks();
    }

    private function registerGates(): void
    {
        // One gate per permission in config/rbac.php (`can:<slug>` middleware).
        // Abilities that are not defined are denied by default.
        foreach (array_keys(config('rbac.permissions')) as $permission) {
            Gate::define($permission, fn (User $user) => $user->hasPermission($permission));
        }

        Gate::policy(User::class, UserPolicy::class);
    }

    private function registerRateLimits(): void
    {
        $email = fn (Request $r) => mb_strtolower(trim((string) $r->input('email')));

        // All login requests per IP. Failed attempts per email + IP are limited
        // separately in AuthController (5 per minute, cleared on success).
        RateLimiter::for('auth-login', fn (Request $r) => Limit::perMinute(20)->by('login-ip:'.$r->ip()));

        RateLimiter::for('auth-register', fn (Request $r) => Limit::perMinute(5)->by('register:'.$r->ip()));

        RateLimiter::for('auth-password', fn (Request $r) => [
            Limit::perMinute(3)->by('password:'.$email($r).'|'.$r->ip()),
            Limit::perMinute(10)->by('password-ip:'.$r->ip()),
        ]);

        RateLimiter::for('auth-account', fn (Request $r) => Limit::perMinute(6)->by('account:'.($r->user()?->id ?: $r->ip())));

        RateLimiter::for('auth-verification', fn (Request $r) => Limit::perMinute(6)->by('verify:'.($r->user()?->id ?: $r->ip())));
    }

    private function configurePasswords(): void
    {
        // Length over composition rules (NIST SP 800-63B). The breached-password
        // check calls an external service (k-anonymity), so production only.
        Password::defaults(fn () => $this->app->isProduction()
            ? Password::min(10)->max(128)->uncompromised()
            : Password::min(10)->max(128));
    }

    private function configureEmailLinks(): void
    {
        $frontend = rtrim((string) config('app.frontend_url'), '/');

        // Reset link opens the web app, which posts token + email to the API.
        ResetPassword::createUrlUsing(fn (User $user, string $token) => $frontend.'/reset-password?'.http_build_query([
            'token' => $token,
            'email' => $user->email,
        ]));

        // Verification link opens the web app with the signed parameters,
        // which it posts to POST /api/v1/auth/email/verify.
        VerifyEmail::createUrlUsing(function (User $user) use ($frontend) {
            $signed = URL::temporarySignedRoute(
                'api.v1.auth.verification.verify',
                now()->addMinutes((int) config('auth.verification.expire', 60)),
                ['id' => $user->getKey(), 'hash' => sha1($user->getEmailForVerification())],
            );

            return $frontend.'/verify-email/confirm?'.parse_url($signed, PHP_URL_QUERY);
        });
    }
}
