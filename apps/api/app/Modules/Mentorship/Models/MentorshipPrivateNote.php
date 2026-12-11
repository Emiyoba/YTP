<?php

namespace App\Modules\Mentorship\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A private note on a mentorship or a session (M7.5b, H30). Read by its author only, ever: only
 * `PrivateNotes` (the author's own routes) and the author's data download touch this table, which a test
 * enforces. Deleted with the author's account.
 *
 * @property string $id
 * @property string $author_id
 * @property ?string $mentorship_id
 * @property ?string $session_id
 * @property string $body
 */
class MentorshipPrivateNote extends Model
{
    use HasUuids;

    public const MAX_LENGTH = 2000;

    protected $fillable = ['author_id', 'mentorship_id', 'session_id', 'body'];
}
