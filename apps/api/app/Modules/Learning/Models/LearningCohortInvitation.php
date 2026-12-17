<?php

namespace App\Modules\Learning\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * An invitation to a cohort, kept by email (M8.9, S4): sent → joined, declined, expired or cancelled.
 *
 * @property string $id
 * @property string $cohort_id
 * @property ?string $email
 * @property ?string $user_id
 * @property string $status
 * @property ?string $sent_by
 * @property Carbon $sent_at
 * @property Carbon $expires_at
 * @property ?Carbon $decided_at
 * @property-read LearningCohort $cohort
 */
class LearningCohortInvitation extends Model
{
    use HasUuids;

    public const SENT = 'sent';

    public const JOINED = 'joined';

    public const DECLINED = 'declined';

    public const EXPIRED = 'expired';

    public const CANCELLED = 'cancelled';

    public const VALID_DAYS = 30;

    /** S4, S16 */
    public const MAX_PER_REQUEST = 100;

    public const MAX_PER_COHORT = 500;

    /** S14: an ended invitation's email is cleared after this many days. */
    public const KEEP_EMAIL_DAYS = 90;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['sent_at' => 'datetime', 'expires_at' => 'datetime', 'decided_at' => 'datetime'];
    }

    public function cohort(): BelongsTo
    {
        return $this->belongsTo(LearningCohort::class, 'cohort_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** S10: what the organisation sees: declined, expired and cancelled look the same. */
    public function shownStatus(): string
    {
        return match ($this->status) {
            self::SENT => 'sent',
            self::JOINED => 'joined',
            default => 'not_joined',
        };
    }
}
