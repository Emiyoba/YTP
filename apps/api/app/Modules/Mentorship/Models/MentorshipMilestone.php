<?php

namespace App\Modules\Mentorship\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A milestone under a goal (M7_PLAN §4.16, M7.5a §4.3). Achieved only when the mentee confirms it (H23): a
 * database trigger refuses any other path.
 *
 * @property string $id
 * @property string $mentorship_id
 * @property string $goal_id
 * @property string $title
 * @property ?string $done_means
 * @property ?Carbon $due_on
 * @property string $status
 * @property ?string $created_by
 * @property ?string $marked_done_by
 * @property ?Carbon $marked_done_at
 * @property ?string $done_note
 * @property ?string $confirmed_by
 * @property ?Carbon $confirmed_at
 * @property ?Carbon $acknowledged_at
 * @property ?string $drop_reason
 * @property ?string $template_id
 */
class MentorshipMilestone extends Model
{
    use HasUuids;

    public const SUGGESTED = 'suggested';

    public const PLANNED = 'planned';

    public const IN_PROGRESS = 'in_progress';

    public const MARKED_DONE = 'marked_done';

    public const ACHIEVED = 'achieved';

    public const DROPPED = 'dropped';

    public const MAX_PER_GOAL = 10;

    protected $fillable = ['mentorship_id', 'goal_id', 'title', 'done_means', 'due_on', 'status', 'created_by', 'position', 'template_id'];

    protected function casts(): array
    {
        return ['due_on' => 'date', 'marked_done_at' => 'datetime', 'confirmed_at' => 'datetime', 'acknowledged_at' => 'datetime'];
    }

    /** @return BelongsTo<MentorshipGoal, $this> */
    public function goal(): BelongsTo
    {
        return $this->belongsTo(MentorshipGoal::class, 'goal_id');
    }

    /** @return BelongsTo<Mentorship, $this> */
    public function mentorship(): BelongsTo
    {
        return $this->belongsTo(Mentorship::class);
    }
}
