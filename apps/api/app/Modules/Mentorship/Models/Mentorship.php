<?php

namespace App\Modules\Mentorship\Models;

use App\Models\User;
use App\Modules\Opportunities\Models\Organisation;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A mentorship between a mentor and a mentee, started by an accepted request (M7.4, K1, D-156). M7.4
 * records that it exists and lets either person end it; agreements, sessions and the other tools come in
 * M7.5. A deleted account's side is set to null; the other person keeps the record.
 *
 * @property string $id
 * @property ?string $mentor_id
 * @property ?string $mentee_id
 * @property ?string $organisation_id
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

    /** Active and paused mentorships count against the mentor's capacity. */
    public const OPEN = [self::ACTIVE, self::PAUSED];

    protected $fillable = ['mentor_id', 'mentee_id', 'organisation_id', 'request_id', 'status', 'started_at'];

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

    /** @return BelongsTo<MentorshipRequest, $this> */
    public function request(): BelongsTo
    {
        return $this->belongsTo(MentorshipRequest::class, 'request_id');
    }

    public function isOpen(): bool
    {
        return in_array($this->status, self::OPEN, true);
    }
}
