<?php

namespace App\Modules\Mentorship\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A weekly time when a mentor is usually available, in the mentor's own time zone (H20). Weekday 1 is
 * Monday (ISO). Bookable slots are made from these in M7.5.
 *
 * @property string $id
 * @property string $mentor_profile_id
 * @property int $weekday
 * @property string $starts_at
 * @property string $ends_at
 */
class MentorAvailabilityRule extends Model
{
    use HasUuids;

    protected $fillable = ['mentor_profile_id', 'weekday', 'starts_at', 'ends_at'];

    protected function casts(): array
    {
        return ['weekday' => 'integer'];
    }
}
