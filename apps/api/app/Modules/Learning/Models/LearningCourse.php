<?php

namespace App\Modules\Learning\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A course's stable identity (M8.3, M8_1_DESIGN §8): provider, slug fixed at creation and status. Its content
 * lives in versions; in M8.3 every course has one draft version.
 *
 * @property string $id
 * @property string $provider_id
 * @property string $slug
 * @property string $status
 * @property ?string $created_by
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read LearningProvider $provider
 */
class LearningCourse extends Model
{
    use HasUuids;

    public const ACTIVE = 'active';

    /** M8.10 (N9): suspended by a moderator: off the catalogue, learners paused, no changes. */
    public const SUSPENDED = 'suspended';

    protected $fillable = ['provider_id', 'slug', 'status', 'created_by'];

    /** @return BelongsTo<LearningProvider, $this> */
    public function provider(): BelongsTo
    {
        return $this->belongsTo(LearningProvider::class, 'provider_id');
    }

    /** @return HasMany<LearningCourseVersion, $this> */
    public function versions(): HasMany
    {
        return $this->hasMany(LearningCourseVersion::class, 'course_id');
    }

    /** @return HasMany<LearningCourseInstructor, $this> */
    public function instructors(): HasMany
    {
        return $this->hasMany(LearningCourseInstructor::class, 'course_id');
    }

    /** The version the editor shows (M8.4): the open one, otherwise the latest. */
    public function currentVersion(): ?LearningCourseVersion
    {
        return $this->openVersion() ?? LearningCourseVersion::where('course_id', $this->id)->orderByDesc('version_no')->first();
    }

    /** The version learners get (M8.5 onwards): the published one, if any. */
    public function publishedVersion(): ?LearningCourseVersion
    {
        return LearningCourseVersion::where('course_id', $this->id)->where('status', LearningCourseVersion::PUBLISHED)->first();
    }

    /** The latest version that was published and is now unpublished or still published (V11). */
    public function lastPublishedVersion(): ?LearningCourseVersion
    {
        return LearningCourseVersion::where('course_id', $this->id)
            ->whereIn('status', [LearningCourseVersion::PUBLISHED, LearningCourseVersion::UNPUBLISHED, LearningCourseVersion::SUPERSEDED])
            ->orderByDesc('version_no')->first();
    }

    /** The open (undecided) version. */
    public function openVersion(): ?LearningCourseVersion
    {
        return LearningCourseVersion::where('course_id', $this->id)->whereIn('status', LearningCourseVersion::OPEN)->first();
    }
}
