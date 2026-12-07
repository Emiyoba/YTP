<?php

namespace App\Modules\Credits\Console;

use App\Modules\Credits\Models\CreditPackage;
use App\Modules\Credits\Services\CreditPrices;
use App\Modules\Payments\Support\Money;
use Illuminate\Console\Command;

/**
 * Creates the TEST credit packages (M4.4, F3: no real prices are set in M4). Refuses to run outside
 * the local and testing environments. Real packages and prices are set by the owner before any live
 * payment provider is connected.
 */
class CreateTestCreditPackages extends Command
{
    protected $signature = 'ytp:credit-packages-test';

    protected $description = 'Create the test credit packages with test prices (local and testing only)';

    /** code => [name, credits, kwacha price in ngwee, dollar price in cents] */
    public const PACKAGES = [
        'test-50' => ['Test pack: 50 credits', 50, 5000, 300],
        'test-120' => ['Test pack: 120 credits', 120, 10000, 600],
    ];

    public function handle(CreditPrices $prices): int
    {
        if (! app()->environment(['local', 'testing'])) {
            $this->error('Test packages are only for the local and testing environments.');

            return self::FAILURE;
        }
        foreach (self::PACKAGES as $code => [$name, $credits, $zmw, $usd]) {
            $package = CreditPackage::firstOrCreate(['code' => $code], ['name' => $name, 'credits' => $credits, 'active' => true]);
            foreach ([new Money($zmw, 'ZMW'), new Money($usd, 'USD')] as $price) {
                if ($package->currentPrice($price->currency)?->amount !== $price->amount) {
                    $prices->set($package, $price);
                }
            }
            $this->info("{$code}: {$credits} credits, ".(new Money($zmw, 'ZMW'))->format().' / '.(new Money($usd, 'USD'))->format());
        }

        return self::SUCCESS;
    }
}
