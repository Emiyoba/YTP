<?php

namespace App\Modules\Mentorship\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One step in a programme's history (M7.7a §4.1, D-179): the programme, an application, a participant, a
 * programme mentor or a manager. Ids and states only. Append-only: a trigger refuses changes, and deletion
 * while the programme exists.
 *
 * @property int $id
 * @property string $programme_id
 * @property string $subject
 * @property string $subject_id
 * @property ?string $from_status
 * @property string $to_status
 * @property string $event
 * @property ?string $actor_id
 * @property Carbon $created_at
 */
class MentorshipProgrammeEvent extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['programme_id', 'subject', 'subject_id', 'from_status', 'to_status', 'event', 'actor_id'];
}
