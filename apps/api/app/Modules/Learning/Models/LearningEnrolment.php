<?php

namespace App\Modules\Learning\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A learner's place on a course (M8.6, D-243), pinned to the version published when they enrolled (A3). One active
 * or completed enrolment per learner and course (A2, partial unique index).
 *
 * @property string $id
 * @property string $user_id
 * @property string $course_id
 * @property string $version_id
 * @property string $source
 * @property ?string $partner_agreement_id
 * @property string $status
 * @property Carbon $enrolled_at
 * @property ?Carbon $completed_at
 * @property ?Carbon $withdrawn_at
 * @property ?Carbon $access_ends_at
 * @property ?Carbon $last_activity_at
 * @property-read User $user
 * @property-read LearningCourse $course
 * @property-read LearningCourseVersion $version
 */
class LearningEnrolment extends Model
{
    use HasUuids;

    public const ACTIVE = 'active';

    public const COMPLETED = 'completed';

    public const WITHDRAWN = 'withdrawn';

    public const EXPIRED = 'expired';

    /** A2: the statuses that hold a learner's one place on a course. */
    public const CURRENT = [self::ACTIVE, self::COMPLETED];

    /** A10: how long learners keep access after their provider leaves. */
    public const ACCESS_AFTER_PROVIDER_LEAVES_DAYS = 90;

    protected $fillable = ['user_id', 'course_id', 'version_id', 'source', 'partner_agreement_id', 'status', 'enrolled_at', 'completed_at', 'withdrawn_at', 'access_ends_at', 'last_activity_at'];

    protected function casts(): array
    {
        return ['enrolled_at' => 'datetime', 'completed_at' => 'datetime', 'withdrawn_at' => 'datetime', 'access_ends_at' => 'datetime', 'last_activity_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<LearningCourse, $this> */
    public function course(): BelongsTo
    {
        return $this->belongsTo(LearningCourse::class, 'course_id');
    }

    /** @return BelongsTo<LearningCourseVersion, $this> */
    public function version(): BelongsTo
    {
        return $this->belongsTo(LearningCourseVersion::class, 'version_id');
    }

    /** @return HasMany<LearningItemCompletion, $this> */
    public function completions(): HasMany
    {
        return $this->hasMany(LearningItemCompletion::class, 'enrolment_id');
    }

    /** @return HasMany<LearningEnrolmentEvent, $this> */
    public function events(): HasMany
    {
        return $this->hasMany(LearningEnrolmentEvent::class, 'enrolment_id');
    }
}
