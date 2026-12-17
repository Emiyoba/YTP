<?php

namespace App\Modules\Learning\Services;

/**
 * Small-number suppression (M8.9, S12, design §7, Z3). A count from 1 to 4 is shown as "fewer than 5"; 0 shows as 0.
 * A total is hidden when, with the counts that are shown, it would give away a suppressed one. M8 only: M7.7b keeps
 * exact counts (Z3).
 */
final class SmallCounts
{
    public const THRESHOLD = 5;

    public const FEWER = 'fewer than 5';

    public const HIDDEN = 'hidden';

    public static function show(int $n): int|string
    {
        return $n > 0 && $n < self::THRESHOLD ? self::FEWER : $n;
    }

    /**
     * A total over `$parts`: hidden when the parts it covers that are suppressed add up to 1 to 4, since the total
     * minus the visible parts would then give away a small number.
     *
     * @param  list<int>  $parts
     */
    public static function total(array $parts): int|string
    {
        $total = array_sum($parts);
        $hidden = array_sum(array_filter($parts, fn (int $n) => $n > 0 && $n < self::THRESHOLD));
        if ($hidden > 0 && $hidden < self::THRESHOLD) {
            return self::HIDDEN;
        }

        return self::show($total);
    }

    /**
     * @param  array<string, int>  $row
     * @return array<string, int|string>
     */
    public static function row(array $row): array
    {
        return array_map(fn (int $n) => self::show($n), $row);
    }
}
