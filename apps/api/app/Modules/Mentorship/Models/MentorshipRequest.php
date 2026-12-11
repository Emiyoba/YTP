<?php

namespace App\Modules\Mentorship\Models;

use App\Models\User;
use App\Modules\Opportunities\Models\Organisation;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A mentee's request for mentorship, to one mentor or to one organisation (M7.4 §4.3, K1, K2, D-156).
 * Organisation requests are offered by a coordinator to one affiliated mentor, who accepts or declines.
 *
 * @property string $id
 * @property string $mentee_id
 * @property ?string $mentor_id
 * @property ?string $organisation_id
 * @property ?string $offered_mentor_id
 * @property string $status
 * @property string $objectives
 * @property ?string $message
 * @property ?string $background
 * @property string $frequency
 * @property int $duration_months
 * @property bool $share_talent_profile
 * @property Carbon $expires_at
 * @property ?Carbon $offered_at
 * @property ?Carbon $responded_at
 * @property ?string $decline_message
 * @property ?string $cancel_reason
 * @property Carbon $created_at
 */
class MentorshipRequest extends Model
{
    use HasUuids;

    public const PENDING = 'pending';

    public const OFFERED = 'offered';

    public const ACCEPTED = 'accepted';

    public const DECLINED = 'declined';

    public const WITHDRAWN = 'withdrawn';

    public const EXPIRED = 'expired';

    public const CANCELLED = 'cancelled';

    public const WAITING = [self::PENDING, self::OFFERED];

    public const FREQUENCIES = ['weekly', 'fortnightly', 'monthly'];

    public const DURATIONS = [1, 3, 6];

    /** H13: each wait is 7 days; an organisation request ends 21 days after it was sent (§4.3). */
    public const WAIT_DAYS = 7;

    public const ORGANISATION_DAYS = 21;

    /** K3 (D-156). */
    public const MAX_WAITING_PER_MENTEE = 3;

    public const MAX_WAITING_PER_MENTOR = 10;

    public const MAX_WAITING_PER_ORGANISATION = 50;

    public const MAX_TOPICS = 3;

    /** The entitlements feature for the monthly limit (K3, D-139). */
    public const FEATURE = 'mentorship.requests';

    protected $fillable = [
        'mentee_id', 'mentor_id', 'organisation_id', 'status', 'objectives', 'message', 'background',
        'frequency', 'duration_months', 'share_talent_profile', 'expires_at',
    ];

    protected function casts(): array
    {
        return [
            'duration_months' => 'integer',
            'share_talent_profile' => 'boolean',
            'expires_at' => 'datetime',
            'offered_at' => 'datetime',
            'responded_at' => 'datetime',
        ];
    }

    /** Pending or offered, and its current wait not yet over. @param Builder<self> $query */
    public function scopeWaiting(Builder $query): void
    {
        $query->whereIn('status', self::WAITING)->where('expires_at', '>', now());
    }

    public function isWaiting(): bool
    {
        return in_array($this->status, self::WAITING, true) && $this->expires_at->isFuture();
    }

    public function toOrganisation(): bool
    {
        return $this->organisation_id !== null;
    }

    /** When an organisation request ends at the latest (§4.3). */
    public function finalDeadline(): Carbon
    {
        return $this->created_at->copy()->addDays(self::ORGANISATION_DAYS);
    }

    /** @return BelongsTo<User, $this> */
    public function mentee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'mentee_id');
    }

    /** @return BelongsTo<User, $this> */
    public function mentor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'mentor_id');
    }

    /** @return BelongsTo<User, $this> */
    public function offeredMentor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'offered_mentor_id');
    }

    /** @return BelongsTo<Organisation, $this> */
    public function organisation(): BelongsTo
    {
        return $this->belongsTo(Organisation::class);
    }

    /** @return BelongsToMany<MentorTopic, $this> */
    public function topics(): BelongsToMany
    {
        return $this->belongsToMany(MentorTopic::class, 'mentorship_request_topics');
    }

    /** @return HasMany<MentorshipRequestEvent, $this> */
    public function events(): HasMany
    {
        return $this->hasMany(MentorshipRequestEvent::class)->orderBy('id');
    }
}
