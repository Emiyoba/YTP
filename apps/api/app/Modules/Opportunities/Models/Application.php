<?php

namespace App\Modules\Opportunities\Models;

use App\Models\User;
use App\Modules\Cvs\Models\CvVersion;
use App\Modules\Documents\Models\Document;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * An application to a posting (M3.5, D-107). Keeps a fixed copy of what was sent; the content never
 * changes afterwards except anonymisation under the retention rule (database guards).
 *
 * @property string $id
 * @property string $posting_id
 * @property ?string $user_id
 * @property string $status
 * @property ?string $cv_version_id
 * @property ?string $cv_title
 * @property ?string $cv_source
 * @property ?array<string, mixed> $cv_content
 * @property ?string $cv_document_id
 * @property ?string $cover_note
 * @property ?list<array{question: string, answer: ?string}> $answers
 * @property ?array<string, mixed> $profile_snapshot
 * @property Carbon $submitted_at
 * @property ?Carbon $decided_at
 * @property ?Carbon $withdrawn_at
 * @property ?Carbon $anonymised_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class Application extends Model
{
    use HasUuids;

    public const SUBMITTED = 'submitted';

    public const UNDER_REVIEW = 'under_review';

    public const SHORTLISTED = 'shortlisted';

    public const SELECTED = 'selected';

    public const UNSUCCESSFUL = 'unsuccessful';

    public const WITHDRAWN = 'withdrawn';

    public const STATUSES = [self::SUBMITTED, self::UNDER_REVIEW, self::SHORTLISTED, self::SELECTED, self::UNSUCCESSFUL, self::WITHDRAWN];

    /** Final decisions; nothing changes after them (withdrawal included). */
    public const FINAL = [self::SELECTED, self::UNSUCCESSFUL, self::WITHDRAWN];

    /** Moves an organisation may make, from each status (mirrors the database guard). */
    public const ORGANISATION_MOVES = [
        self::SUBMITTED => [self::UNDER_REVIEW, self::SHORTLISTED, self::UNSUCCESSFUL],
        self::UNDER_REVIEW => [self::SHORTLISTED, self::UNSUCCESSFUL],
        self::SHORTLISTED => [self::SELECTED, self::UNSUCCESSFUL],
    ];

    public const MAX_DOCUMENTS = 5;

    public const MAX_COVER_NOTE = 3000;

    public const MAX_ANSWER = 1000;

    /** Anonymised this many months after the posting closes, unless selected (item D5). */
    public const RETENTION_MONTHS = 12;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'cv_content' => 'array', 'answers' => 'array', 'profile_snapshot' => 'array', 'submitted_at' => 'datetime',
            'decided_at' => 'datetime', 'withdrawn_at' => 'datetime', 'anonymised_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Posting, $this> */
    public function posting(): BelongsTo
    {
        return $this->belongsTo(Posting::class);
    }

    /** @return BelongsTo<User, $this> */
    public function applicant(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** @return BelongsTo<CvVersion, $this> */
    public function cvVersion(): BelongsTo
    {
        return $this->belongsTo(CvVersion::class);
    }

    /** @return BelongsTo<Document, $this> */
    public function cvDocument(): BelongsTo
    {
        return $this->belongsTo(Document::class, 'cv_document_id');
    }

    /** @return BelongsToMany<Document, $this> */
    public function documents(): BelongsToMany
    {
        return $this->belongsToMany(Document::class, 'application_documents')->withPivot('position')->orderByPivot('position');
    }

    /** @return HasMany<ApplicationEvent, $this> */
    public function events(): HasMany
    {
        return $this->hasMany(ApplicationEvent::class)->orderBy('created_at')->orderBy('id');
    }

    /** @return HasMany<ApplicationView, $this> */
    public function views(): HasMany
    {
        return $this->hasMany(ApplicationView::class)->orderByDesc('created_at');
    }

    /** @return HasMany<ApplicationNote, $this> */
    public function notes(): HasMany
    {
        return $this->hasMany(ApplicationNote::class)->orderBy('created_at');
    }
}
