<?php

namespace App\Modules\Opportunities\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Whether a person's job alerts also go by email, and the token of the one-click unsubscribe link
 * (M3.9.1, D-128 J3); how often alerts come, and whether recommendations are shown and emailed
 * (M3.10, D-134 T3, T6). Created with the defaults the first time it is needed; with no row, the
 * defaults apply (straight away, recommendations in YTP, no recommendation emails).
 *
 * @property string $user_id
 * @property bool $email_enabled
 * @property string $unsubscribe_token
 * @property ?Carbon $email_changed_at
 * @property string $frequency
 * @property bool $recommendations_enabled
 * @property bool $recommendations_email
 * @property ?Carbon $recommendations_changed_at
 */
class JobAlertPreference extends Model
{
    public const INSTANT = 'instant';

    public const DAILY = 'daily';

    public const FREQUENCIES = [self::INSTANT, self::DAILY];

    protected $primaryKey = 'user_id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'email_enabled' => 'boolean', 'email_changed_at' => 'datetime',
            'recommendations_enabled' => 'boolean', 'recommendations_email' => 'boolean', 'recommendations_changed_at' => 'datetime',
        ];
    }

    public static function for(string $userId): self
    {
        return self::firstOrCreate(['user_id' => $userId], [
            'email_enabled' => true, 'unsubscribe_token' => Str::random(48),
            'frequency' => self::INSTANT, 'recommendations_enabled' => true, 'recommendations_email' => false,
        ]);
    }

    /** The person's choices without creating a row. @return array{email_enabled: bool, frequency: string, recommendations_enabled: bool, recommendations_email: bool} */
    public static function settings(string $userId): array
    {
        $p = self::find($userId);

        return [
            'email_enabled' => $p === null || $p->email_enabled,
            'frequency' => $p->frequency ?? self::INSTANT,
            'recommendations_enabled' => $p === null || $p->recommendations_enabled,
            'recommendations_email' => $p !== null && $p->recommendations_email,
        ];
    }
}
