<?php

namespace App\Modules\Mentorship\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One step in a mentorship request's history (M7.4 §4.1). Append-only: a trigger refuses changes and
 * deletion while the request exists.
 *
 * @property int $id
 * @property string $mentorship_request_id
 * @property ?string $from_status
 * @property string $to_status
 * @property string $event
 * @property ?string $actor_id
 * @property Carbon $created_at
 */
class MentorshipRequestEvent extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['mentorship_request_id', 'from_status', 'to_status', 'event', 'actor_id'];
}
