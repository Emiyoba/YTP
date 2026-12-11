<?php

namespace App\Modules\Mentorship\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * An online mentorship session (M7_PLAN §4.5, M7.5a §4.4, D-161). Stored in UTC. The meeting link is seen only
 * by participants, never in lists, emails, calendar files, history or the data download (§4.4).
 *
 * @property string $id
 * @property ?string $mentorship_id
 * @property ?string $programme_id
 * @property string $kind
 * @property ?string $organiser_id
 * @property string $title
 * @property ?string $objectives
 * @property Carbon $starts_at
 * @property int $duration_minutes
 * @property Carbon $ends_at
 * @property string $status
 * @property ?string $meeting_provider_id
 * @property ?string $meeting_link
 * @property bool $booked
 * @property ?string $proposed_by
 * @property int $sequence
 * @property ?Carbon $reschedule_starts_at
 * @property ?int $reschedule_duration
 * @property ?string $reschedule_by
 * @property ?string $cancel_kind
 * @property ?string $cancelled_by
 * @property ?string $cancel_reason
 * @property bool $cancelled_late
 * @property ?Carbon $cancelled_at
 * @property ?string $outcome_by
 * @property ?Carbon $outcome_at
 * @property ?string $disputed_by
 * @property ?string $dispute_note
 * @property ?Carbon $disputed_at
 */
class MentorshipSession extends Model
{
    use HasUuids;

    public const PROPOSED = 'proposed';

    public const SCHEDULED = 'scheduled';

    public const RESCHEDULE_REQUESTED = 'reschedule_requested';

    public const COMPLETED = 'completed';

    public const MISSED = 'missed';

    public const CANCELLED = 'cancelled';

    public const DISPUTED = 'disputed';

    /** Sessions still to come: they hold the time and count against L4. */
    public const UPCOMING = [self::PROPOSED, self::SCHEDULED, self::RESCHEDULE_REQUESTED];

    /** Sessions that are fixed in the calendar. */
    public const FIXED = [self::SCHEDULED, self::RESCHEDULE_REQUESTED];

    public const DURATIONS = [30, 45, 60, 90];

    public const MAX_UPCOMING = 4;

    public const MIN_HOURS_AHEAD = 24;

    public const MAX_DAYS_AHEAD = 90;

    public const BOOKING_DAYS_AHEAD = 28;

    public const LATE_CANCEL_HOURS = 24;

    public const DISPUTE_DAYS = 7;

    public const ONE_TO_ONE = 'one_to_one';

    public const GROUP = 'group';

    /** A programme-wide session (M7.7b, P11): for a programme, never a mentorship; names hidden from participants. */
    public const PROGRAMME = 'programme';

    /** At most this many people in a programme session, the organiser included. */
    public const PROGRAMME_MAX = 50;

    public const PROGRAMME_MAX_UPCOMING = 10;

    /** Kinds with an organiser and invitees who accept or decline (group and programme sessions). */
    public const MANY = [self::GROUP, self::PROGRAMME];

    /** Group sessions (L8): 2 to 20 invited mentees; at most this many upcoming per mentor. */
    public const GROUP_MIN = 2;

    public const GROUP_MAX = 20;

    public const GROUP_MAX_UPCOMING = 4;

    protected $fillable = ['mentorship_id', 'programme_id', 'kind', 'organiser_id', 'title', 'objectives', 'starts_at', 'duration_minutes', 'ends_at', 'status', 'booked', 'proposed_by'];

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime', 'ends_at' => 'datetime', 'reschedule_starts_at' => 'datetime', 'cancelled_at' => 'datetime',
            'outcome_at' => 'datetime', 'disputed_at' => 'datetime', 'booked' => 'boolean', 'cancelled_late' => 'boolean',
            'duration_minutes' => 'integer', 'reschedule_duration' => 'integer', 'sequence' => 'integer',
        ];
    }

    /** @return BelongsTo<Mentorship, $this> */
    public function mentorship(): BelongsTo
    {
        return $this->belongsTo(Mentorship::class);
    }

    /** @return BelongsTo<User, $this> */
    public function organiser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'organiser_id');
    }

    /** @return BelongsTo<MeetingProvider, $this> */
    public function provider(): BelongsTo
    {
        return $this->belongsTo(MeetingProvider::class, 'meeting_provider_id');
    }

    /** @return HasMany<MentorshipSessionParticipant, $this> */
    public function participants(): HasMany
    {
        return $this->hasMany(MentorshipSessionParticipant::class, 'session_id');
    }

    /** @param Builder<MentorshipSession> $query */
    public function scopeUpcoming(Builder $query): void
    {
        $query->whereIn('status', self::UPCOMING)->where('ends_at', '>', now());
    }

    public function isUpcoming(): bool
    {
        return in_array($this->status, self::UPCOMING, true) && $this->ends_at->isFuture();
    }
}
