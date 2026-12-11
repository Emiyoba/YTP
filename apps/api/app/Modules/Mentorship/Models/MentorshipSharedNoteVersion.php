<?php

namespace App\Modules\Mentorship\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One saved version of a shared note (M7.5b). Append-only (the history guard).
 *
 * @property int $id
 * @property string $note_id
 * @property ?string $actor_id
 * @property int $version
 * @property string $body
 */
class MentorshipSharedNoteVersion extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['note_id', 'actor_id', 'version', 'body'];

    protected function casts(): array
    {
        return ['version' => 'integer'];
    }
}
