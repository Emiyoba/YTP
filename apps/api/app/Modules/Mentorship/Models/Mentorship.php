<?php

namespace App\Modules\Mentorship\Models;

use App\Models\User;
use App\Modules\Opportunities\Models\Organisation;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A mentorship between a mentor and a mentee, started by an accepted request (M7.4, K1, D-156). Either
 * person can pause, resume or end it; M7.5a (D-161) adds the agreement, goals, milestones and sessions. A
 * deleted account's side is set to null; the other person keeps the record.
 *
 * @property string $id
 * @property ?string $mentor_id
 * @property ?string $mentee_id
 * @property ?string $organisation_id
 * @property ?string $programme_id
 * @property ?string $request_id
 * @property string $status
 * @property Carbon $started_at
 * @property ?Carbon $ended_at
 * @property ?string $ended_by
 * @property ?string $end_reason
 * @property ?string $end_note
 */
class Mentorship extends Model
{
    use HasUuids;

    public const ACTIVE = 'active';

    public const PAUSED = 'paused';

    public const COMPLETED = 'completed';

    public const CANCELLED = 'cancelled';

    /** M7.9a (T7): moderation holds the mentorship; nothing can be written until it is reinstated or ended. */
    public const SUSPENDED = 'suspended';

    /** M7.9a (T7): ended by moderation. */
    public const TERMINATED = 'terminated';

    /** Active and paused mentorships count against the mentor's capacity. */
    public const OPEN = [self::ACTIVE, self::PAUSED];

    protected $fillable = ['mentor_id', 'mentee_id', 'organisation_id', 'programme_id', 'request_id', 'status', 'started_at'];

    protected function casts(): array
    {
        return ['started_at' => 'datetime', 'ended_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function mentor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'mentor_id');
    }

    /** @return BelongsTo<User, $this> */
    public function mentee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'mentee_id');
    }

    /** @return BelongsTo<Organisation, $this> */
    public function organisation(): BelongsTo
    {
        return $this->belongsTo(Organisation::class);
    }

    /** @return BelongsTo<MentorshipProgramme, $this> M7.7a: the programme it is part of, if any. */
    public function programme(): BelongsTo
    {
        return $this->belongsTo(MentorshipProgramme::class, 'programme_id');
    }

    /** @return BelongsTo<MentorshipRequest, $this> */
    public function request(): BelongsTo
    {
        return $this->belongsTo(MentorshipRequest::class, 'request_id');
    }

    /** @return HasMany<MentorshipAgreement, $this> */
    public function agreements(): HasMany
    {
        return $this->hasMany(MentorshipAgreement::class)->orderByDesc('version');
    }

    /** @return HasMany<MentorshipGoal, $this> */
    public function goals(): HasMany
    {
        return $this->hasMany(MentorshipGoal::class)->orderBy('position')->orderBy('created_at');
    }

    /** @return HasMany<MentorshipSession, $this> */
    public function sessions(): HasMany
    {
        return $this->hasMany(MentorshipSession::class);
    }

    /** @return HasMany<MentorshipCheckin, $this> */
    public function checkins(): HasMany
    {
        return $this->hasMany(MentorshipCheckin::class);
    }

    public function isOpen(): bool
    {
        return in_array($this->status, self::OPEN, true);
    }

    /** Whether the user is the mentor or the mentee. */
    public function involves(string $userId): bool
    {
        return $this->mentor_id === $userId || $this->mentee_id === $userId;
    }

    /** The other person's id, for the mentor or the mentee. */
    public function otherId(string $userId): ?string
    {
        return $this->mentor_id === $userId ? $this->mentee_id : $this->mentor_id;
    }
}
