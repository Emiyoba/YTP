<?php

namespace App\Modules\Learning\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A provider's request to review a restricting moderation action (M8.10, N11, D-262): one per action, decided by a
 * different moderator. Decided once (database guard).
 *
 * @property string $id
 * @property string $action_id
 * @property ?string $submitted_by
 * @property string $message
 * @property string $status
 * @property ?string $decided_by
 * @property ?string $decision_reason
 * @property ?Carbon $decided_at
 * @property Carbon $created_at
 */
class LearningAppeal extends Model
{
    use HasUuids;

    public const PENDING = 'pending';

    public const UPHELD = 'upheld';

    public const OVERTURNED = 'overturned';

    public const MAX_MESSAGE = 2000;

    protected $fillable = ['action_id', 'submitted_by', 'message'];

    protected function casts(): array
    {
        return ['decided_at' => 'datetime'];
    }

    /** @return BelongsTo<LearningModerationAction, $this> */
    public function action(): BelongsTo
    {
        return $this->belongsTo(LearningModerationAction::class, 'action_id');
    }

    /** @return BelongsTo<User, $this> */
    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }
}
