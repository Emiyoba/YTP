<?php

namespace App\Modules\Talent\Support;

use Illuminate\Support\Carbon;

/**
 * Month-precision dates (D-048): "YYYY-MM" in the API, the first day of the
 * month in the database. "Now" is the current month in Africa/Lusaka.
 */
final class MonthDate
{
    public const FORMAT = '/^(19|20)\d{2}-(0[1-9]|1[0-2])$/';

    public const EARLIEST = '1950-01';

    public static function parse(?string $value): ?Carbon
    {
        if ($value === null || ! preg_match(self::FORMAT, $value)) {
            return null;
        }

        return Carbon::createFromFormat('!Y-m', $value, 'UTC')->startOfMonth();
    }

    /** First day of the current Lusaka month as a plain UTC date. */
    public static function thisMonth(): Carbon
    {
        $now = Carbon::now('Africa/Lusaka');

        return Carbon::create($now->year, $now->month, 1, 0, 0, 0, 'UTC');
    }

    public static function format(?Carbon $date): ?string
    {
        return $date?->format('Y-m');
    }
}
