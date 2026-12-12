<?php

namespace App\Modules\Mentorship\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A request to review a restricting moderation action (M7.9a, T8, D-199): one per action, decided by a different
 * moderator.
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
class MentorshipAppeal extends Model
{
    use HasUuids;

    public const PENDING = 'pending';

    public const MAX_MESSAGE = 2000;

    protected $fillable = ['action_id', 'submitted_by', 'message'];

    protected function casts(): array
    {
        return ['decided_at' => 'datetime'];
    }

    /** @return BelongsTo<MentorshipModerationAction, $this> */
    public function action(): BelongsTo
    {
        return $this->belongsTo(MentorshipModerationAction::class, 'action_id');
    }

    /** @return BelongsTo<User, $this> */
    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }
}
