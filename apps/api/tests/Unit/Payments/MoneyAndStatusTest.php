<?php

namespace Tests\Unit\Payments;

use App\Modules\Payments\Support\Money;
use App\Modules\Payments\Support\PaymentStatus;
use App\Modules\Payments\Support\RefundStatus;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** M4.1 (M4_PLAN, D-012, F2): whole minor units, two currencies, and the status rules. */
class MoneyAndStatusTest extends TestCase
{
    /** @return array<string, array{int, string, string}> */
    public static function formats(): array
    {
        return [
            'K100.00' => [10000, 'ZMW', 'K100.00'],
            'K25.50' => [2550, 'ZMW', 'K25.50'],
            'K0.05' => [5, 'ZMW', 'K0.05'],
            'K0.00' => [0, 'ZMW', 'K0.00'],
            'K1,250.00' => [125000, 'ZMW', 'K1,250.00'],
            'US$3.00' => [300, 'USD', 'US$3.00'],
            'US$0.99' => [99, 'USD', 'US$0.99'],
        ];
    }

    #[DataProvider('formats')]
    public function test_amounts_are_shown_without_floating_point(int $amount, string $currency, string $shown): void
    {
        $this->assertSame($shown, (new Money($amount, $currency))->format());
    }

    public function test_only_kwacha_and_dollars_and_never_negative(): void
    {
        $this->assertTrue(Money::isSupported('ZMW'));
        $this->assertTrue(Money::isSupported('USD'));
        foreach (['zmw', 'EUR', 'ZAR', '', 'usd'] as $currency) {
            $this->assertFalse(Money::isSupported($currency), $currency);
            try {
                new Money(100, $currency);
                $this->fail("{$currency} accepted");
            } catch (InvalidArgumentException) {
            }
        }
        $this->expectException(InvalidArgumentException::class);
        new Money(-1, 'ZMW');
    }

    public function test_equality_needs_the_same_amount_and_currency(): void
    {
        $this->assertTrue((new Money(500, 'ZMW'))->equals(new Money(500, 'ZMW')));
        $this->assertFalse((new Money(500, 'ZMW'))->equals(new Money(500, 'USD')));
        $this->assertFalse((new Money(500, 'ZMW'))->equals(new Money(501, 'ZMW')));
        $this->assertSame(['amount' => 500, 'currency' => 'USD'], (new Money(500, 'USD'))->toArray());
    }

    public function test_only_a_pending_payment_moves_and_only_to_a_final_status(): void
    {
        foreach (PaymentStatus::cases() as $from) {
            foreach (PaymentStatus::cases() as $to) {
                $allowed = $from === PaymentStatus::Pending && $to !== PaymentStatus::Pending;
                $this->assertSame($allowed, $from->canMoveTo($to), "{$from->value} -> {$to->value}");
            }
            $this->assertSame($from !== PaymentStatus::Pending, $from->isFinal());
        }
        $this->assertSame(['pending', 'succeeded', 'failed', 'cancelled', 'expired'], array_map(fn ($s) => $s->value, PaymentStatus::cases()));
    }

    public function test_only_a_pending_refund_moves(): void
    {
        foreach (RefundStatus::cases() as $from) {
            foreach (RefundStatus::cases() as $to) {
                $this->assertSame($from === RefundStatus::Pending && $to !== RefundStatus::Pending, $from->canMoveTo($to), "{$from->value} -> {$to->value}");
            }
        }
    }
}
