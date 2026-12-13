<?php

namespace App\Modules\Mentorship\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A mentorship monitoring threshold (M7.9b, T15, D-202): one row per key, seeded with the defaults.
 *
 * @property string $key
 * @property int $value
 * @property ?string $updated_by
 * @property Carbon $updated_at
 */
class MentorshipSetting extends Model
{
    public const CREATED_AT = null;

    public $incrementing = false;

    protected $primaryKey = 'key';

    protected $keyType = 'string';

    /** key => [default, min, max] */
    public const KEYS = [
        'nudge_days' => [21, 7, 60],
        'flag_days' => [45, 14, 120],
        'checkin_days' => [28, 14, 90],
    ];

    protected $fillable = ['key', 'value', 'updated_by'];

    protected function casts(): array
    {
        return ['value' => 'integer'];
    }

    /** The current value, or the default if the row is missing. */
    public static function get(string $key): int
    {
        return (int) (self::whereKey($key)->value('value') ?? self::KEYS[$key][0]);
    }
}
