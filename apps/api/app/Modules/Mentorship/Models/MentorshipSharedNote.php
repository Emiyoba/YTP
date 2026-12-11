<?php

namespace App\Modules\Mentorship\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A participant's shared note on a session (M7.5b §4.5): every participant reads it; its author edits it for 48
 * hours after first saving it, and each save is kept as a version.
 *
 * @property string $id
 * @property string $session_id
 * @property ?string $author_id
 * @property string $body
 * @property Carbon $editable_until
 * @property int $version
 */
class MentorshipSharedNote extends Model
{
    use HasUuids;

    public const EDIT_HOURS = 48;

    public const MAX_LENGTH = 4000;

    protected $fillable = ['session_id', 'author_id', 'body', 'editable_until', 'version'];

    protected function casts(): array
    {
        return ['editable_until' => 'datetime', 'version' => 'integer'];
    }

    public function isLocked(): bool
    {
        return now()->gt($this->editable_until);
    }

    /** @return HasMany<MentorshipSharedNoteVersion, $this> */
    public function versions(): HasMany
    {
        return $this->hasMany(MentorshipSharedNoteVersion::class, 'note_id')->orderBy('version');
    }
}
