<?php

namespace App\Modules\Opportunities\Models;

use App\Models\User;
use App\Modules\Talent\Models\Province;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A job or internship posting (M3.3, D-105). Drafts may be incomplete; publishing needs a verified
 * organisation and every required field (also database guards). Closed postings are frozen.
 *
 * @property string $id
 * @property string $organisation_id
 * @property ?string $created_by
 * @property string $status
 * @property string $type
 * @property string $title
 * @property ?string $description
 * @property ?string $responsibilities
 * @property ?string $requirements
 * @property ?string $education_level
 * @property ?string $experience_level
 * @property ?string $province_id
 * @property ?string $town
 * @property ?string $work_arrangement
 * @property ?string $employment_type
 * @property ?int $openings
 * @property ?Carbon $opens_on
 * @property ?Carbon $closes_at
 * @property list<string> $questions
 * @property ?int $pay_min
 * @property ?int $pay_max
 * @property ?string $pay_period
 * @property ?int $duration_weeks
 * @property ?bool $is_paid
 * @property ?string $supervisor_role
 * @property ?string $learning_objectives
 * @property ?bool $counts_as_attachment
 * @property ?Carbon $no_fees_confirmed_at
 * @property ?Carbon $published_at
 * @property ?Carbon $closed_at
 * @property ?string $closed_reason
 * @property ?Carbon $archived_at
 * @property string $moderation_status
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class Posting extends Model
{
    use HasUuids;

    public const DRAFT = 'draft';

    public const PUBLISHED = 'published';

    public const CLOSED = 'closed';

    public const ARCHIVED = 'archived';

    public const STATUSES = [self::DRAFT, self::PUBLISHED, self::CLOSED, self::ARCHIVED];

    /** Moderation (M3.6): visible, hidden (reversible) or removed. */
    public const VISIBLE = 'visible';

    public const HIDDEN = 'hidden';

    public const REMOVED = 'removed';

    public const TYPES = ['job', 'internship'];

    public const EXPERIENCE_LEVELS = ['entry', 'junior', 'mid', 'senior'];

    public const WORK_ARRANGEMENTS = ['on_site', 'hybrid', 'remote'];

    public const EMPLOYMENT_TYPES = ['full_time', 'part_time', 'contract', 'temporary'];

    public const PAY_PERIODS = ['hour', 'month', 'year'];

    /** Drafts and published postings per organisation. */
    public const MAX_OPEN_PER_ORGANISATION = 50;

    public const MAX_SKILLS = 15;

    public const MAX_QUESTIONS = 5;

    /** The closing date can be at most this many days ahead when published or changed. */
    public const MAX_DAYS_OPEN = 180;

    /** M3.9.2 (J5): a posting closed early can be reopened once, within this many days of closing. */
    public const REOPEN_DAYS = 30;

    /** Changes to these after publication are recorded and shown (M3_PLAN §M3.3). */
    public const CORE_TERMS = ['pay_min', 'pay_max', 'pay_period', 'is_paid', 'province_id', 'town', 'work_arrangement', 'employment_type', 'closes_at'];

    /** Fields owners and the creator may set; status and dates are set by the service. */
    protected $fillable = [
        'type', 'title', 'description', 'responsibilities', 'requirements', 'education_level', 'experience_level',
        'province_id', 'town', 'work_arrangement', 'employment_type', 'openings', 'opens_on', 'closes_at', 'questions',
        'pay_min', 'pay_max', 'pay_period', 'duration_weeks', 'is_paid', 'supervisor_role', 'learning_objectives', 'counts_as_attachment',
    ];

    protected $attributes = ['status' => self::DRAFT, 'questions' => '[]', 'moderation_status' => self::VISIBLE];

    protected function casts(): array
    {
        return [
            'opens_on' => 'date', 'closes_at' => 'datetime', 'questions' => 'array', 'is_paid' => 'boolean',
            'counts_as_attachment' => 'boolean', 'no_fees_confirmed_at' => 'datetime', 'published_at' => 'datetime',
            'closed_at' => 'datetime', 'archived_at' => 'datetime', 'reopened_at' => 'datetime', 'reopen_count' => 'integer', 'openings' => 'integer', 'pay_min' => 'integer',
            'pay_max' => 'integer', 'duration_weeks' => 'integer',
        ];
    }

    /** Published and before its closing date (a posting past its date counts as closed before the sweep runs). */
    public function isOpen(): bool
    {
        return $this->status === self::PUBLISHED && $this->closes_at !== null && $this->closes_at->isFuture();
    }

    /** The status as people should see it. */
    public function effectiveStatus(): string
    {
        return $this->status === self::PUBLISHED && ! $this->isOpen() ? self::CLOSED : $this->status;
    }

    /**
     * Fields still needed before publishing (empty when complete). Mirrors the database guard.
     *
     * @return list<string>
     */
    public function missingForPublication(): array
    {
        $missing = [];
        foreach (['description', 'responsibilities', 'requirements', 'experience_level', 'work_arrangement', 'employment_type', 'openings', 'closes_at'] as $field) {
            if ($this->{$field} === null || $this->{$field} === '') {
                $missing[] = $field;
            }
        }
        if ($this->work_arrangement !== 'remote' && $this->province_id === null) {
            $missing[] = 'province_id';
        }
        if ($this->type === 'internship') {
            foreach (['duration_weeks', 'is_paid', 'supervisor_role', 'learning_objectives', 'counts_as_attachment'] as $field) {
                if ($this->{$field} === null || $this->{$field} === '') {
                    $missing[] = $field;
                }
            }
            if ($this->is_paid === true && $this->pay_min === null) {
                $missing[] = 'pay_min';
            }
        }

        return $missing;
    }

    /** @return BelongsTo<Organisation, $this> */
    public function organisation(): BelongsTo
    {
        return $this->belongsTo(Organisation::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return BelongsTo<Province, $this> */
    public function province(): BelongsTo
    {
        return $this->belongsTo(Province::class);
    }

    /** @return HasMany<PostingSkill, $this> */
    public function skills(): HasMany
    {
        return $this->hasMany(PostingSkill::class)->orderBy('position');
    }

    /** @return HasMany<PostingRevision, $this> */
    public function revisions(): HasMany
    {
        return $this->hasMany(PostingRevision::class)->orderByDesc('created_at');
    }
}
