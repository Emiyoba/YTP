<?php

namespace App\Modules\Mentorship\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One step in a mentorship's history (M7.5a §4.1, D-161): pause, resume, agreements, end. Append-only.
 *
 * @property int $id
 * @property string $mentorship_id
 * @property ?string $actor_id
 * @property string $event
 * @property ?string $note
 * @property Carbon $created_at
 */
class MentorshipEvent extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['mentorship_id', 'actor_id', 'event', 'note'];
}
