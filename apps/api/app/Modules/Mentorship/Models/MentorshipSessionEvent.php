<?php

namespace App\Modules\Mentorship\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One change to a session (M7.5a §4.1). Append-only; never holds the meeting link.
 *
 * @property int $id
 * @property string $session_id
 * @property ?string $actor_id
 * @property string $event
 * @property ?string $note
 * @property Carbon $created_at
 */
class MentorshipSessionEvent extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['session_id', 'actor_id', 'event', 'note'];
}
