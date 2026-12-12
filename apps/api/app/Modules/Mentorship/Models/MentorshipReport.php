<?php

namespace App\Modules\Mentorship\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A report about something in mentorship (M7.9a, T2, D-199), or an automatic one from repeated feedback concerns
 * (T11). The reported side never learns who reported (T4). Never deleted.
 *
 * @property string $id
 * @property ?string $reporter_id
 * @property bool $automatic
 * @property string $target_type
 * @property string $target_id
 * @property ?string $subject_id
 * @property ?string $mentorship_id
 * @property ?string $programme_id
 * @property ?string $organisation_id
 * @property string $reason
 * @property ?string $details
 * @property string $status
 * @property ?string $handled_by
 * @property ?Carbon $handled_at
 * @property Carbon $created_at
 */
class MentorshipReport extends Model
{
    use HasUuids;

    public const TARGETS = ['mentor_profile', 'mentorship', 'message', 'material', 'session', 'programme', 'announcement'];

    /** What a person may give as the reason (T2); `repeated_concerns` is only for automatic reports (T11). */
    public const REASONS = ['unsafe', 'harassment', 'inappropriate', 'in_person', 'spam', 'copyright', 'other'];

    public const OPEN = 'open';

    public const ACTIONED = 'actioned';

    public const DISMISSED = 'dismissed';

    /** At most this many reports a day per person (T2). */
    public const PER_DAY = 10;

    public const MAX_DETAILS = 2000;

    protected $fillable = ['reporter_id', 'automatic', 'target_type', 'target_id', 'subject_id', 'mentorship_id', 'programme_id', 'organisation_id', 'reason', 'details', 'status'];

    protected function casts(): array
    {
        return ['automatic' => 'boolean', 'handled_at' => 'datetime'];
    }

    public function isOpen(): bool
    {
        return $this->status === self::OPEN;
    }

    /** @return BelongsTo<User, $this> */
    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reporter_id');
    }

    /** @return BelongsTo<User, $this> */
    public function subject(): BelongsTo
    {
        return $this->belongsTo(User::class, 'subject_id');
    }

    /** @return BelongsTo<Mentorship, $this> */
    public function mentorship(): BelongsTo
    {
        return $this->belongsTo(Mentorship::class, 'mentorship_id');
    }

    /** @return BelongsTo<MentorshipProgramme, $this> */
    public function programme(): BelongsTo
    {
        return $this->belongsTo(MentorshipProgramme::class, 'programme_id');
    }
}
