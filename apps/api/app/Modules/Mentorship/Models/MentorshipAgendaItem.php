<?php

namespace App\Modules\Mentorship\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * An agenda item on a session (M7.5b §4.5). Any participant adds them until the session ends and ticks them off.
 *
 * @property string $id
 * @property string $session_id
 * @property ?string $author_id
 * @property string $text
 * @property bool $done
 * @property int $position
 */
class MentorshipAgendaItem extends Model
{
    use HasUuids;

    public const MAX_PER_SESSION = 30;

    protected $table = 'mentorship_session_agenda_items';

    protected $fillable = ['session_id', 'author_id', 'text', 'done', 'position'];

    protected function casts(): array
    {
        return ['done' => 'boolean', 'position' => 'integer'];
    }
}
