<?php

namespace Tests\Feature\Payments;

use App\Modules\Payments\Gateway\PaymentGateway;
use App\Modules\Payments\Gateway\PaymentsUnavailable;
use App\Modules\Payments\Gateways\Fake\FakeGateway;
use App\Modules\Payments\PaymentsServiceProvider;
use RuntimeException;
use Tests\TestCase;

/** M4.1 (M4_PLAN §M4.1, F8, D-013): which gateway runs where. */
class PaymentGatewayConfigurationTest extends TestCase
{
    public function test_the_test_gateway_is_bound_in_testing(): void
    {
        $this->assertSame('fake', config('payments.gateway'));
        $gateway = $this->app->make(PaymentGateway::class);
        $this->assertInstanceOf(FakeGateway::class, $gateway);
        $this->assertSame($gateway, $this->app->make(PaymentGateway::class));
    }

    public function test_the_app_refuses_to_start_with_the_test_gateway_outside_local_and_testing(): void
    {
        foreach (['production', 'staging', 'e2e'] as $environment) {
            try {
                PaymentsServiceProvider::assertSafeConfiguration($environment, 'fake');
                $this->fail("{$environment} accepted");
            } catch (RuntimeException $e) {
                $this->assertStringContainsString('must not be configured', $e->getMessage());
            }
            // No gateway at all is safe: payments are simply unavailable.
            PaymentsServiceProvider::assertSafeConfiguration($environment, null);
        }
        PaymentsServiceProvider::assertSafeConfiguration('local', 'fake');
        PaymentsServiceProvider::assertSafeConfiguration('testing', 'fake');
    }

    public function test_booting_the_provider_in_production_with_the_test_gateway_fails(): void
    {
        $this->app['env'] = 'production';
        try {
            $this->expectException(RuntimeException::class);
            (new PaymentsServiceProvider($this->app))->boot();
        } finally {
            $this->app['env'] = 'testing';
        }
    }

    public function test_with_no_or_an_unknown_gateway_payments_are_unavailable(): void
    {
        foreach ([null, '', 'mtn', 'stripe'] as $name) {
            try {
                PaymentsServiceProvider::makeGateway($this->app, $name);
                $this->fail(var_export($name, true).' accepted');
            } catch (PaymentsUnavailable) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_the_production_default_is_no_gateway(): void
    {
        $config = static function (string $environment): mixed {
            $previous = getenv('APP_ENV');
            putenv("APP_ENV={$environment}");
            $_ENV['APP_ENV'] = $_SERVER['APP_ENV'] = $environment;
            try {
                return (require base_path('config/payments.php'))['gateway'];
            } finally {
                putenv('APP_ENV='.$previous);
                $_ENV['APP_ENV'] = $_SERVER['APP_ENV'] = $previous;
            }
        };
        if (getenv('PAYMENT_GATEWAY') !== false) {
            $this->markTestSkipped('PAYMENT_GATEWAY is set in this environment.');
        }
        $this->assertNull($config('production'));
        $this->assertSame('fake', $config('local'));
    }
}
