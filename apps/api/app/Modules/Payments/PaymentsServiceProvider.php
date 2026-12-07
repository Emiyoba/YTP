<?php

namespace App\Modules\Payments;

use App\Modules\Payments\Gateway\PaymentGateway;
use App\Modules\Payments\Gateway\PaymentsUnavailable;
use App\Modules\Payments\Gateways\Fake\FakeGateway;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\ServiceProvider;
use RuntimeException;

/**
 * M4 payments (M4_PLAN, D-115): binds the configured gateway behind the PaymentGateway interface.
 * This is the only place outside the gateway's own folder that names a provider.
 */
class PaymentsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(PaymentGateway::class, fn (Application $app) => self::makeGateway($app, config('payments.gateway')));
    }

    public function boot(): void
    {
        // F8: the application refuses to start with the test gateway configured outside local and testing.
        self::assertSafeConfiguration($this->app->environment(), config('payments.gateway'));
    }

    public static function assertSafeConfiguration(string $environment, mixed $gateway): void
    {
        if ($gateway === 'fake' && ! in_array($environment, FakeGateway::ENVIRONMENTS, true)) {
            throw new RuntimeException("PAYMENT_GATEWAY=fake is a test gateway and must not be configured in the [{$environment}] environment.");
        }
    }

    public static function makeGateway(Application $app, mixed $name): PaymentGateway
    {
        return match ($name) {
            'fake' => new FakeGateway(
                $app->make('cache')->store(),
                (string) (config('payments.fake.secret') ?: hash_hmac('sha256', 'ytp-fake-gateway-callbacks', (string) config('app.key'))),
                $app->environment(),
            ),
            null, '' => throw new PaymentsUnavailable('No payment gateway is configured.'),
            default => throw new PaymentsUnavailable('The configured payment gateway is not supported.'),
        };
    }
}
