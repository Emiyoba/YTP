<?php

namespace App\Modules\Mentorship\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A day the mentor takes no bookings (L3), a date in the mentor's own time zone.
 *
 * @property string $id
 * @property string $mentor_profile_id
 * @property Carbon $day
 */
class MentorDayOff extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    public const MAX_AHEAD = 60;

    protected $table = 'mentor_days_off';

    protected $fillable = ['mentor_profile_id', 'day'];

    protected function casts(): array
    {
        return ['day' => 'date'];
    }
}
