<?php

namespace App\Modules\Opportunities\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * A moderation action with its reason (M3.6, D-110). Append-only; a reversal is a new action that
 * points to the one it reverses.
 *
 * @property string $id
 * @property string $organisation_id
 * @property ?string $posting_id
 * @property string $action
 * @property string $reason
 * @property ?string $moderator_id
 * @property ?string $reverses_id
 * @property Carbon $created_at
 */
class OpportunityModerationAction extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    /** Actions that restrict, and so can be appealed. */
    public const RESTRICTING = ['hide_posting', 'remove_posting', 'suspend_organisation'];

    public const LABELS = [
        'hide_posting' => 'Posting hidden',
        'remove_posting' => 'Posting removed',
        'restore_posting' => 'Posting restored',
        'suspend_organisation' => 'Organisation suspended',
        'lift_suspension' => 'Suspension lifted',
    ];

    protected $guarded = [];

    /** @return BelongsTo<User, $this> */
    public function moderator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'moderator_id');
    }

    /** @return BelongsTo<Posting, $this> */
    public function posting(): BelongsTo
    {
        return $this->belongsTo(Posting::class);
    }

    /** @return HasOne<OpportunityAppeal, $this> */
    public function appeal(): HasOne
    {
        return $this->hasOne(OpportunityAppeal::class, 'action_id');
    }

    /** @return HasOne<self, $this> the action that reversed this one, if any */
    public function reversal(): HasOne
    {
        return $this->hasOne(self::class, 'reverses_id');
    }
}
