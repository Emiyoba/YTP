<?php

namespace App\Modules\Mentorship\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Private feedback after a completed session or when a mentorship ends (M7.9b, T10, D-202). The person written
 * about never reads an answer or comment; a mentor sees only a summary once enough mentees answered.
 * Append-only.
 *
 * @property string $id
 * @property string $mentorship_id
 * @property ?string $session_id
 * @property ?string $author_id
 * @property ?string $about_id
 * @property string $author_role
 * @property string $kind
 * @property int $useful
 * @property int $respectful
 * @property int $relevant
 * @property int $reliable
 * @property ?string $objectives_met
 * @property ?string $comment
 * @property Carbon $created_at
 */
class MentorshipFeedback extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    protected $table = 'mentorship_feedback';

    public const SCORES = ['useful', 'respectful', 'relevant', 'reliable'];

    public const OBJECTIVES = ['yes', 'partly', 'no'];

    public const MAX_COMMENT = 1000;

    /** A mentor's summary shows only after this many answers from at least SUMMARY_PEOPLE different mentees (T10). */
    public const SUMMARY_ANSWERS = 5;

    public const SUMMARY_PEOPLE = 3;

    /** T11: "respectful" at or below this from at least CONCERN_PEOPLE people within CONCERN_DAYS opens a report. */
    public const CONCERN_SCORE = 2;

    public const CONCERN_PEOPLE = 2;

    public const CONCERN_DAYS = 90;

    /** End feedback can be given for this many days after a mentorship ends. */
    public const END_DAYS = 30;

    /** Session feedback can be given for this many days after a session is completed. */
    public const SESSION_DAYS = 14;

    protected $fillable = ['mentorship_id', 'session_id', 'author_id', 'about_id', 'author_role', 'kind', 'useful', 'respectful', 'relevant', 'reliable', 'objectives_met', 'comment'];

    protected function casts(): array
    {
        return ['useful' => 'integer', 'respectful' => 'integer', 'relevant' => 'integer', 'reliable' => 'integer'];
    }

    /** @return BelongsTo<Mentorship, $this> */
    public function mentorship(): BelongsTo
    {
        return $this->belongsTo(Mentorship::class);
    }
}
