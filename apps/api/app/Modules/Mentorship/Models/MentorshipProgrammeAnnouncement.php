<?php

namespace App\Modules\Mentorship\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A one-way announcement from a programme's managers to its participants, its mentors or both (M7.8b, Q13,
 * D-189). Nobody replies, so participants never see each other. Never changed after it is posted.
 *
 * @property string $id
 * @property string $programme_id
 * @property ?string $author_id
 * @property string $audience
 * @property string $body
 * @property Carbon $posted_at
 */
class MentorshipProgrammeAnnouncement extends Model
{
    use HasUuids;

    public $timestamps = false;

    public const AUDIENCES = ['participants', 'mentors', 'both'];

    public const MAX_LENGTH = 2000;

    /** At most this many announcements a day per programme. */
    public const PER_DAY = 10;

    /** Each view shows at most this many of the latest announcements. */
    public const SHOWN = 50;

    protected $fillable = ['programme_id', 'author_id', 'audience', 'body', 'posted_at'];

    protected function casts(): array
    {
        return ['posted_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    /** @return BelongsTo<MentorshipProgramme, $this> */
    public function programme(): BelongsTo
    {
        return $this->belongsTo(MentorshipProgramme::class, 'programme_id');
    }
}
