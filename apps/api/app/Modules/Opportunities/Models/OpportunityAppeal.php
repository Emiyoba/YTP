<?php

namespace App\Modules\Opportunities\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * An organisation's request to review a moderation action (M3.6, D-110). Decided once, by someone
 * other than the moderator who acted (database guard).
 *
 * @property string $id
 * @property string $action_id
 * @property string $organisation_id
 * @property ?string $submitted_by
 * @property string $message
 * @property string $status
 * @property ?string $decided_by
 * @property ?string $decision_reason
 * @property ?Carbon $decided_at
 * @property Carbon $created_at
 */
class OpportunityAppeal extends Model
{
    use HasUuids;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['decided_at' => 'datetime'];
    }

    /** @return BelongsTo<OpportunityModerationAction, $this> */
    public function action(): BelongsTo
    {
        return $this->belongsTo(OpportunityModerationAction::class, 'action_id');
    }

    /** @return BelongsTo<User, $this> */
    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }
}
