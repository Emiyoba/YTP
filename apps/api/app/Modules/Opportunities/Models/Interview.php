<?php

namespace App\Modules\Opportunities\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * An interview proposed for a shortlisted application (M3.9.3, D-128 J6). The proposal never changes:
 * a new time is a new proposal and the old one is "replaced".
 *
 * @property string $id
 * @property string $application_id
 * @property ?string $proposed_by
 * @property Carbon $starts_at
 * @property int $duration_minutes
 * @property string $mode
 * @property ?string $location
 * @property ?string $video_link
 * @property ?string $note
 * @property string $status
 * @property ?string $applicant_message
 * @property ?Carbon $responded_at
 * @property ?string $cancel_reason
 * @property ?string $cancelled_by
 * @property ?Carbon $closed_at
 * @property Carbon $created_at
 */
class Interview extends Model
{
    use HasUuids;

    public const PROPOSED = 'proposed';

    public const ACCEPTED = 'accepted';

    public const CHANGE_REQUESTED = 'change_requested';

    public const CANCELLED = 'cancelled';

    public const REPLACED = 'replaced';

    /** An interview still being arranged or agreed. */
    public const OPEN = [self::PROPOSED, self::ACCEPTED, self::CHANGE_REQUESTED];

    public const MODES = ['in_person', 'video', 'phone'];

    public const MIN_MINUTES = 15;

    public const MAX_MINUTES = 240;

    public const MAX_DAYS_AHEAD = 180;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'responded_at' => 'datetime', 'closed_at' => 'datetime', 'duration_minutes' => 'integer'];
    }

    public function application(): BelongsTo
    {
        return $this->belongsTo(Application::class);
    }
}
