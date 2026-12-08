<?php

namespace App\Modules\Opportunities\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * How a member of an organisation hears about new applications (M3.10.1, D-134 T1): straight away
 * (the default, also when there is no row) or one summary a day at 07:00 Lusaka.
 *
 * @property string $user_id
 * @property string $organisation_id
 * @property string $mode
 */
class EmployerNoticePreference extends Model
{
    public const INSTANT = 'instant';

    public const DAILY = 'daily';

    public const MODES = [self::INSTANT, self::DAILY];

    public $incrementing = false;

    protected $primaryKey = 'user_id';

    protected $keyType = 'string';

    protected $guarded = [];

    public static function modeFor(string $userId, string $organisationId): string
    {
        return self::where('user_id', $userId)->where('organisation_id', $organisationId)->value('mode') ?? self::INSTANT;
    }
}
