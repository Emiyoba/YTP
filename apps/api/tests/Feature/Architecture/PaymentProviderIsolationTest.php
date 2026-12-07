<?php

namespace Tests\Feature\Architecture;

use Tests\TestCase;

/**
 * M4.1 (PROJECT_CONTEXT, ARCHITECTURE §5, D-115): no provider-specific code in business logic.
 * Only a gateway's own folder and the payments service provider (which binds the configured
 * gateway) may name a provider implementation. Everything else uses the PaymentGateway interface.
 */
class PaymentProviderIsolationTest extends TestCase
{
    private const ALLOWED_PREFIXES = [
        'app/Modules/Payments/Gateways/',
        'app/Modules/Payments/PaymentsServiceProvider.php',
    ];

    public function test_only_gateway_folders_and_the_provider_name_a_gateway_implementation(): void
    {
        $violations = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path('app'), \FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }
            $relative = str_replace('\\', '/', substr($file->getPathname(), strlen(base_path()) + 1));
            foreach (self::ALLOWED_PREFIXES as $prefix) {
                if (str_starts_with($relative, $prefix)) {
                    continue 2;
                }
            }
            if (preg_match('/Payments\\\\Gateways\\\\|\bFakeGateway\b|\bFakeScenario\b/', (string) file_get_contents($file->getPathname()))) {
                $violations[] = $relative;
            }
        }

        $this->assertSame([], $violations, 'Use the PaymentGateway interface instead of a provider class.');
    }
}
