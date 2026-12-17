<?php

namespace App\Modules\Learning\Models;

use App\Modules\Entitlements\Services\Sponsors;
use App\Modules\Opportunities\Models\Organisation;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * An organisation provider's group of learners (M8.9, S2): draft → open → closed → archived. Guarded in the database.
 *
 * @property string $id
 * @property string $organisation_id
 * @property string $provider_id
 * @property string $name
 * @property ?string $note
 * @property int $places
 * @property Carbon $starts_on
 * @property ?Carbon $ends_on
 * @property string $status
 * @property ?string $partner_agreement_id
 * @property ?string $link_code
 * @property bool $link_enabled
 * @property ?string $created_by
 * @property ?Carbon $opened_at
 * @property ?Carbon $closed_at
 * @property ?Carbon $archived_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Organisation $organisation
 * @property-read LearningProvider $provider
 */
class LearningCohort extends Model
{
    use HasUuids;

    public const DRAFT = 'draft';

    public const OPEN = 'open';

    public const CLOSED = 'closed';

    public const ARCHIVED = 'archived';

    public const MAX_COURSES = 10;

    public const MAX_PLACES = 1000;

    /** S16: open cohorts per organisation. */
    public const MAX_OPEN = 20;

    /** S5, S16: cohort link codes, from an alphabet without look-alike characters. */
    public const CODE_ALPHABET = '23456789ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz';

    public const CODE_LENGTH = 24;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'places' => 'integer', 'starts_on' => 'date', 'ends_on' => 'date', 'link_enabled' => 'boolean',
            'opened_at' => 'datetime', 'closed_at' => 'datetime', 'archived_at' => 'datetime',
        ];
    }

    public function organisation(): BelongsTo
    {
        return $this->belongsTo(Organisation::class);
    }

    public function provider(): BelongsTo
    {
        return $this->belongsTo(LearningProvider::class);
    }

    public function courses(): BelongsToMany
    {
        return $this->belongsToMany(LearningCourse::class, 'learning_cohort_courses', 'cohort_id', 'course_id')->withPivot('position')->orderBy('learning_cohort_courses.position');
    }

    public function members(): HasMany
    {
        return $this->hasMany(LearningCohortMember::class, 'cohort_id');
    }

    public function invitations(): HasMany
    {
        return $this->hasMany(LearningCohortInvitation::class, 'cohort_id');
    }

    public function events(): HasMany
    {
        return $this->hasMany(LearningCohortEvent::class, 'cohort_id');
    }

    public function sponsored(): bool
    {
        return $this->partner_agreement_id !== null;
    }

    /** M8.9 (S8): the sponsoring partner's name, asked of the Entitlements module (M5a §1). */
    public function sponsorName(): ?string
    {
        return app(Sponsors::class)->brief($this->partner_agreement_id)['partner_name'] ?? null;
    }
}
