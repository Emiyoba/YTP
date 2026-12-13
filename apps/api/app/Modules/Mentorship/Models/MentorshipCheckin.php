<?php

namespace App\Modules\Mentorship\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * "How is your mentorship going?" for the mentee (M7.9b, T12, D-202). Only YTP staff with `mentorship.monitor`
 * read answers; skipping is never shown to anyone.
 *
 * @property string $id
 * @property string $mentorship_id
 * @property string $mentee_id
 * @property Carbon $due_at
 * @property ?string $answer
 * @property ?string $comment
 * @property ?Carbon $answered_at
 * @property ?Carbon $closed_at
 * @property ?string $followed_up_by
 * @property ?string $follow_up_note
 * @property ?Carbon $followed_up_at
 * @property Carbon $created_at
 */
class MentorshipCheckin extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    public const ANSWERS = ['well', 'okay', 'not_well'];

    /** An unanswered check-in closes after this many days. */
    public const OPEN_DAYS = 14;

    public const MAX_COMMENT = 500;

    protected $fillable = ['mentorship_id', 'mentee_id', 'due_at'];

    protected function casts(): array
    {
        return ['due_at' => 'datetime', 'answered_at' => 'datetime', 'closed_at' => 'datetime', 'followed_up_at' => 'datetime'];
    }

    public function isOpen(): bool
    {
        return $this->answered_at === null && $this->closed_at === null;
    }

    /** @return BelongsTo<Mentorship, $this> */
    public function mentorship(): BelongsTo
    {
        return $this->belongsTo(Mentorship::class);
    }

    /** @return BelongsTo<User, $this> */
    public function mentee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'mentee_id');
    }
}
