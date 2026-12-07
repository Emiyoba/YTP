<?php

namespace App\Modules\Credits\Services;

use App\Models\User;
use App\Modules\Credits\Models\CreditPackage;
use App\Modules\Credits\Models\CreditPackagePrice;
use App\Modules\Payments\Support\Money;
use App\Modules\Talent\Models\Country;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Prices and the currency rule (M4.4, D-120; F2, F3).
 *  - People in Zambia pay in kwacha, everyone else in US dollars. The billing country is confirmed
 *    by the person at checkout; YTP only suggests it (a Zambian province on the profile, or, when
 *    the hosting sets it and it is trusted, the request's country header). No location is stored.
 *  - Each package has one fixed price per currency, never converted from an exchange rate. A price
 *    is never edited: setting a new one ends the old one, so history keeps the price that was paid.
 */
class CreditPrices
{
    public const ZAMBIA = 'ZM';

    public static function currencyFor(string $billingCountry): string
    {
        return strtoupper($billingCountry) === self::ZAMBIA ? 'ZMW' : 'USD';
    }

    public static function isCountry(string $code): bool
    {
        return Country::where('iso_alpha2', strtoupper($code))->where('status', 'active')->exists();
    }

    /** The country YTP suggests at checkout, or null. Only a suggestion: the person confirms it. */
    public static function suggestedCountry(User $user, ?string $countryHeader): ?string
    {
        if ($user->talentProfile()->whereNotNull('province_id')->exists()) {
            return self::ZAMBIA;
        }
        $header = strtoupper((string) $countryHeader);
        if (config('payments.trust_country_header') && preg_match('/^[A-Z]{2}$/', $header) && self::isCountry($header)) {
            return $header;
        }

        return null;
    }

    /** Sets a package's price in one currency, ending the current one. */
    public function set(CreditPackage $package, Money $price, ?User $by = null): CreditPackagePrice
    {
        if ($price->isZero()) {
            throw new InvalidArgumentException('A price must be more than zero.');
        }

        return DB::transaction(function () use ($package, $price, $by) {
            CreditPackage::whereKey($package->id)->lockForUpdate()->first();
            CreditPackagePrice::where('package_id', $package->id)->where('currency', $price->currency)->whereNull('valid_until')->update(['valid_until' => now()]);

            return CreditPackagePrice::create(['package_id' => $package->id, 'currency' => $price->currency, 'amount' => $price->amount, 'valid_from' => now(), 'set_by' => $by?->id]);
        });
    }
}
