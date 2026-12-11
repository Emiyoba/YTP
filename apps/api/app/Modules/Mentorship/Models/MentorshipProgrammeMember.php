<?php

namespace App\Modules\Mentorship\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A confirmed participant (M7.7a, P5, P9, D-179): waiting_for_mentor → offered (to one programme mentor, 7 days)
 * → matched (a programme mentorship); back to waiting when the offer is declined or lapses, or the mentorship
 * ends; left, removed or completed.
 *
 * @property string $id
 * @property string $programme_id
 * @property string $application_id
 * @property string $mentee_id
 * @property string $status
 * @property ?string $offered_mentor_id
 * @property ?Carbon $offered_at
 * @property ?Carbon $offer_expires_at
 * @property ?string $mentorship_id
 * @property Carbon $joined_at
 * @property ?Carbon $ended_at
 * @property ?string $removal_reason
 */
class MentorshipProgrammeMember extends Model
{
    use HasUuids;

    public const WAITING = 'waiting_for_mentor';

    public const OFFERED = 'offered';

    public const MATCHED = 'matched';

    public const LEFT = 'left';

    public const REMOVED = 'removed';

    public const COMPLETED = 'completed';

    /** Taking part: holds a place. */
    public const OPEN = [self::WAITING, self::OFFERED, self::MATCHED];

    public const OFFER_DAYS = 7;

    protected $fillable = ['programme_id', 'application_id', 'mentee_id', 'status', 'joined_at'];

    protected function casts(): array
    {
        return ['offered_at' => 'datetime', 'offer_expires_at' => 'datetime', 'joined_at' => 'datetime', 'ended_at' => 'datetime'];
    }

    /** @return BelongsTo<MentorshipProgramme, $this> */
    public function programme(): BelongsTo
    {
        return $this->belongsTo(MentorshipProgramme::class, 'programme_id');
    }

    /** @return BelongsTo<User, $this> */
    public function mentee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'mentee_id');
    }

    /** @return BelongsTo<User, $this> */
    public function offeredMentor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'offered_mentor_id');
    }

    /** @return BelongsTo<MentorshipProgrammeApplication, $this> */
    public function application(): BelongsTo
    {
        return $this->belongsTo(MentorshipProgrammeApplication::class, 'application_id');
    }

    /** @return BelongsTo<Mentorship, $this> */
    public function mentorship(): BelongsTo
    {
        return $this->belongsTo(Mentorship::class);
    }

    public function isOpen(): bool
    {
        return in_array($this->status, self::OPEN, true);
    }
}
