<?php

namespace App\Modules\Opportunities\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Whether a person's job alerts also go by email, and the token of the one-click unsubscribe link
 * (M3.9.1, D-128 J3). Created with email on the first time it is needed.
 *
 * @property string $user_id
 * @property bool $email_enabled
 * @property string $unsubscribe_token
 * @property ?Carbon $email_changed_at
 */
class JobAlertPreference extends Model
{
    protected $primaryKey = 'user_id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['email_enabled' => 'boolean', 'email_changed_at' => 'datetime'];
    }

    public static function for(string $userId): self
    {
        return self::firstOrCreate(['user_id' => $userId], ['email_enabled' => true, 'unsubscribe_token' => Str::random(48)]);
    }
}
