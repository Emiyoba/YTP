<?php

namespace App\Modules\Mentorship\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A goal from an accepted agreement (M7.5a §4.3). Never deleted; a later version may drop it.
 *
 * @property string $id
 * @property string $mentorship_id
 * @property string $agreement_id
 * @property string $title
 * @property ?string $description
 * @property string $status
 * @property int $position
 */
class MentorshipGoal extends Model
{
    use HasUuids;

    public const ACTIVE = 'active';

    public const DROPPED = 'dropped';

    protected $fillable = ['mentorship_id', 'agreement_id', 'title', 'description', 'status', 'position'];

    /** @return HasMany<MentorshipMilestone, $this> */
    public function milestones(): HasMany
    {
        return $this->hasMany(MentorshipMilestone::class, 'goal_id')->orderBy('position')->orderBy('created_at');
    }
}
