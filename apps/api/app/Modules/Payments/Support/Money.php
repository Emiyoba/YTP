<?php

namespace App\Modules\Payments\Support;

use InvalidArgumentException;

/**
 * An amount of money in whole minor units (ngwee for ZMW, cents for USD) with its currency
 * (D-012: integers only, never floats). The currencies are fixed by M4 decision F2 (D-115):
 * kwacha for people in Zambia, US dollars outside Zambia.
 */
final class Money
{
    /** currency => [symbol, minor units per major unit] */
    public const CURRENCIES = [
        'ZMW' => ['symbol' => 'K', 'minor' => 100],
        'USD' => ['symbol' => 'US$', 'minor' => 100],
    ];

    public function __construct(
        public readonly int $amount,
        public readonly string $currency,
    ) {
        if ($amount < 0) {
            throw new InvalidArgumentException('An amount of money cannot be negative.');
        }
        if (! array_key_exists($currency, self::CURRENCIES)) {
            throw new InvalidArgumentException("Currency [{$currency}] is not supported.");
        }
    }

    public static function isSupported(string $currency): bool
    {
        return array_key_exists($currency, self::CURRENCIES);
    }

    public function equals(self $other): bool
    {
        return $this->amount === $other->amount && $this->currency === $other->currency;
    }

    public function isZero(): bool
    {
        return $this->amount === 0;
    }

    /** For display only, for example K50.00 or US$3.00. */
    public function format(): string
    {
        ['symbol' => $symbol, 'minor' => $minor] = self::CURRENCIES[$this->currency];
        $digits = strlen((string) ($minor - 1));

        return $symbol.number_format(intdiv($this->amount, $minor)).'.'.str_pad((string) ($this->amount % $minor), $digits, '0', STR_PAD_LEFT);
    }

    /** @return array{amount: int, currency: string} */
    public function toArray(): array
    {
        return ['amount' => $this->amount, 'currency' => $this->currency];
    }
}
