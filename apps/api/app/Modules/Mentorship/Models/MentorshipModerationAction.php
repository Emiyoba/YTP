<?php

namespace App\Modules\Mentorship\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * A moderator's action in mentorship (M7.9a, T7, D-199), with the reason the person sees. Append-only; a
 * reversal is a new action that points to the one it reverses.
 *
 * @property string $id
 * @property string $target_type
 * @property string $target_id
 * @property ?string $subject_id
 * @property ?string $organisation_id
 * @property string $action
 * @property string $reason
 * @property ?string $moderator_id
 * @property ?string $report_id
 * @property ?string $reverses_id
 * @property Carbon $created_at
 */
class MentorshipModerationAction extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    /** Each action and what it acts on. */
    public const ACTIONS = [
        'warn_person' => 'person',
        'hide_profile' => 'mentor_profile', 'restore_profile' => 'mentor_profile',
        'suspend_mentorship' => 'mentorship', 'reinstate_mentorship' => 'mentorship', 'end_mentorship' => 'mentorship',
        'hide_material' => 'material', 'restore_material' => 'material',
        'hide_programme' => 'programme', 'restore_programme' => 'programme',
    ];

    /** Actions that restrict someone and can be appealed (T8); a warning restricts nothing. */
    public const RESTRICTING = ['hide_profile', 'suspend_mentorship', 'end_mentorship', 'hide_material', 'hide_programme'];

    /** The action that undoes each restricting one (ending a mentorship is undone by reinstating it). */
    public const UNDO = [
        'hide_profile' => 'restore_profile', 'suspend_mentorship' => 'reinstate_mentorship', 'end_mentorship' => 'reinstate_mentorship',
        'hide_material' => 'restore_material', 'hide_programme' => 'restore_programme',
    ];

    public const MAX_REASON = 1000;

    protected $fillable = ['target_type', 'target_id', 'subject_id', 'organisation_id', 'action', 'reason', 'moderator_id', 'report_id', 'reverses_id'];

    /** @return BelongsTo<User, $this> */
    public function moderator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'moderator_id');
    }

    /** @return BelongsTo<User, $this> */
    public function subject(): BelongsTo
    {
        return $this->belongsTo(User::class, 'subject_id');
    }

    /** @return HasOne<self, $this> */
    public function reversal(): HasOne
    {
        return $this->hasOne(self::class, 'reverses_id');
    }

    /** @return HasOne<MentorshipAppeal, $this> */
    public function appeal(): HasOne
    {
        return $this->hasOne(MentorshipAppeal::class, 'action_id');
    }
}
