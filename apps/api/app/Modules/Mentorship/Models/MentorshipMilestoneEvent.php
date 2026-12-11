<?php

namespace App\Modules\Mentorship\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One state change of a milestone (M7_PLAN §4.16 "History"). Append-only.
 *
 * @property int $id
 * @property string $milestone_id
 * @property ?string $actor_id
 * @property string $event
 * @property ?string $from_status
 * @property string $to_status
 * @property ?string $comment
 * @property Carbon $created_at
 */
class MentorshipMilestoneEvent extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['milestone_id', 'actor_id', 'event', 'from_status', 'to_status', 'comment'];
}
