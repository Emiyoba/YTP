<?php

namespace App\Modules\Learning\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * A moderator's action in the Learning Centre (M8.10, N8 to N10, D-262), with the reason the provider sees.
 * Append-only; a reversal is a new action that points to the one it reverses.
 *
 * @property string $id
 * @property string $target_type
 * @property string $target_id
 * @property ?string $provider_id
 * @property ?string $organisation_id
 * @property string $action
 * @property string $reason
 * @property ?string $moderator_id
 * @property ?string $report_id
 * @property ?string $reverses_id
 * @property Carbon $created_at
 */
class LearningModerationAction extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    /** Each action and what it acts on. */
    public const ACTIONS = [
        'warn_provider' => 'provider', 'suspend_provider' => 'provider', 'reinstate_provider' => 'provider',
        'hide_item' => 'item', 'restore_item' => 'item',
        'unpublish_course' => 'course', 'republish_course' => 'course', 'suspend_course' => 'course', 'reinstate_course' => 'course',
    ];

    /** Actions that restrict a provider and can be appealed once (N11); a warning restricts nothing. */
    public const RESTRICTING = ['hide_item', 'unpublish_course', 'suspend_course', 'suspend_provider'];

    /** The action that undoes each restricting one. */
    public const UNDO = [
        'hide_item' => 'restore_item', 'unpublish_course' => 'republish_course',
        'suspend_course' => 'reinstate_course', 'suspend_provider' => 'reinstate_provider',
    ];

    public const LABELS = [
        'warn_provider' => 'Warn the provider', 'suspend_provider' => 'Suspend the provider', 'reinstate_provider' => 'Reinstate the provider',
        'hide_item' => 'Hide the item', 'restore_item' => 'Restore the item',
        'unpublish_course' => 'Unpublish the course', 'republish_course' => 'Publish the course again',
        'suspend_course' => 'Suspend the course', 'reinstate_course' => 'Reinstate the course',
    ];

    public const MAX_REASON = 1000;

    protected $fillable = ['target_type', 'target_id', 'provider_id', 'organisation_id', 'action', 'reason', 'moderator_id', 'report_id', 'reverses_id'];

    /** @return BelongsTo<User, $this> */
    public function moderator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'moderator_id');
    }

    /** @return BelongsTo<LearningProvider, $this> */
    public function provider(): BelongsTo
    {
        return $this->belongsTo(LearningProvider::class, 'provider_id');
    }

    /** @return HasOne<self, $this> */
    public function reversal(): HasOne
    {
        return $this->hasOne(self::class, 'reverses_id');
    }

    /** @return HasOne<LearningAppeal, $this> */
    public function appeal(): HasOne
    {
        return $this->hasOne(LearningAppeal::class, 'action_id');
    }
}
