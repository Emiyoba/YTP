<?php

namespace App\Modules\Mentorship\Models;

use App\Modules\Opportunities\Models\Organisation;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A mentorship programme run by an organisation that offers mentorship (M7.7a, M7_7_PLAN §4.2, D-179).
 * draft → published → applications_open → applications_closed → active → completed; suspended (and resumed
 * to where it was); archived once completed. Dates are calendar days in Africa/Lusaka.
 *
 * @property string $id
 * @property string $organisation_id
 * @property string $title
 * @property string $summary
 * @property string $description
 * @property ?string $objectives
 * @property list<string> $eligibility
 * @property string $admission
 * @property int $places
 * @property ?int $per_mentor_limit
 * @property Carbon $applications_open_on
 * @property Carbon $applications_close_on
 * @property Carbon $starts_on
 * @property Carbon $ends_on
 * @property string $status
 * @property ?string $suspended_from
 * @property ?string $status_note
 * @property ?Carbon $published_at
 * @property ?Carbon $started_at
 * @property ?Carbon $completed_at
 * @property ?Carbon $archived_at
 * @property ?Carbon $ending_notice_sent_at
 * @property ?string $created_by
 */
class MentorshipProgramme extends Model
{
    use HasUuids;

    public const DRAFT = 'draft';

    public const PUBLISHED = 'published';

    public const OPEN = 'applications_open';

    public const CLOSED = 'applications_closed';

    public const ACTIVE = 'active';

    public const COMPLETED = 'completed';

    public const SUSPENDED = 'suspended';

    public const ARCHIVED = 'archived';

    public const STATUSES = [self::DRAFT, self::PUBLISHED, self::OPEN, self::CLOSED, self::ACTIVE, self::COMPLETED, self::SUSPENDED, self::ARCHIVED];

    /** Shown in discovery (when the organisation is visible too). */
    public const LISTED = [self::PUBLISHED, self::OPEN, self::CLOSED, self::ACTIVE];

    /** Still running: can be changed, suspended or completed. */
    public const RUNNING = [self::DRAFT, self::PUBLISHED, self::OPEN, self::CLOSED, self::ACTIVE, self::SUSPENDED];

    public const ADMISSIONS = ['reviewed', 'first_come'];

    /** P7 (D-179). */
    public const MAX_PER_ORGANISATION = 20;

    public const MAX_PLACES = 500;

    public const MAX_ELIGIBILITY = 8;

    public const MAX_TOPICS = 5;

    public const MAX_MONTHS = 18;

    /** P8: the completion notice goes this many days before the end date. */
    public const ENDING_NOTICE_DAYS = 14;

    protected $fillable = [
        'organisation_id', 'title', 'summary', 'description', 'objectives', 'eligibility', 'admission', 'places', 'per_mentor_limit',
        'applications_open_on', 'applications_close_on', 'starts_on', 'ends_on', 'status', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'eligibility' => 'array', 'places' => 'integer', 'per_mentor_limit' => 'integer',
            'applications_open_on' => 'date', 'applications_close_on' => 'date', 'starts_on' => 'date', 'ends_on' => 'date',
            'published_at' => 'datetime', 'started_at' => 'datetime', 'completed_at' => 'datetime', 'archived_at' => 'datetime',
            'ending_notice_sent_at' => 'datetime', 'moderation_hidden_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Organisation, $this> */
    public function organisation(): BelongsTo
    {
        return $this->belongsTo(Organisation::class);
    }

    /** @return BelongsToMany<MentorTopic, $this> */
    public function topics(): BelongsToMany
    {
        return $this->belongsToMany(MentorTopic::class, 'mentorship_programme_topics', 'programme_id', 'mentor_topic_id')->orderBy('name');
    }

    /** @return HasMany<MentorshipProgrammeManager, $this> */
    public function managers(): HasMany
    {
        return $this->hasMany(MentorshipProgrammeManager::class, 'programme_id');
    }

    /** The status that decides what may happen now: a suspended programme counts as where it was suspended. */
    public function phase(): string
    {
        return $this->status === self::SUSPENDED ? (string) $this->suspended_from : $this->status;
    }

    public function isRunning(): bool
    {
        return in_array($this->status, self::RUNNING, true);
    }
}
