<?php

namespace App\Modules\Learning\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One step in a course version's history (M8.4). Append-only: a database trigger refuses changes, except clearing
 * the actor when their account is deleted.
 *
 * @property string $id
 * @property string $version_id
 * @property string $event
 * @property ?string $from_status
 * @property ?string $to_status
 * @property ?string $actor_id
 * @property ?string $reason
 * @property ?string $review_id
 * @property Carbon $created_at
 * @property-read ?User $actor
 * @property-read ?LearningReview $review
 */
class LearningVersionEvent extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    protected $fillable = ['version_id', 'event', 'from_status', 'to_status', 'actor_id', 'reason', 'review_id'];

    /** @return BelongsTo<User, $this> */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    /** @return BelongsTo<LearningReview, $this> */
    public function review(): BelongsTo
    {
        return $this->belongsTo(LearningReview::class, 'review_id');
    }
}
