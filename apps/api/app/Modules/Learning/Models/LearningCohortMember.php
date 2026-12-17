<?php

namespace App\Modules\Learning\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Carbon;

/**
 * Someone who joined a cohort (M8.9, S6, S7).
 *
 * @property string $id
 * @property string $cohort_id
 * @property string $user_id
 * @property string $through
 * @property ?string $invitation_id
 * @property Carbon $joined_at
 * @property ?Carbon $left_at
 * @property-read LearningCohort $cohort
 * @property-read User $user
 */
class LearningCohortMember extends Model
{
    use HasUuids;

    public const INVITATION = 'invitation';

    public const LINK = 'link';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['joined_at' => 'datetime', 'left_at' => 'datetime'];
    }

    public function cohort(): BelongsTo
    {
        return $this->belongsTo(LearningCohort::class, 'cohort_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function enrolments(): BelongsToMany
    {
        return $this->belongsToMany(LearningEnrolment::class, 'learning_cohort_enrolments', 'member_id', 'enrolment_id')->withPivot('made_by_cohort');
    }
}
