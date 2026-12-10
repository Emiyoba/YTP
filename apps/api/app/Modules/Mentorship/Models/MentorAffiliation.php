<?php

namespace App\Modules\Mentorship\Models;

use App\Models\User;
use App\Modules\Opportunities\Models\Organisation;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A mentor linked to an organisation by their own acceptance, without membership (M7.3, J1, D-151).
 *
 * @property string $id
 * @property string $organisation_id
 * @property string $user_id
 * @property string $status
 * @property ?string $invited_by
 * @property Carbon $invited_at
 * @property Carbon $expires_at
 * @property ?Carbon $responded_at
 * @property ?Carbon $ended_at
 * @property ?string $ended_by
 * @property ?string $end_reason
 * @property bool $show_on_profile
 */
class MentorAffiliation extends Model
{
    use HasUuids;

    public const INVITED = 'invited';

    public const ACTIVE = 'active';

    public const DECLINED = 'declined';

    public const ENDED = 'ended';

    public const EXPIRED = 'expired';

    public const REVOKED = 'revoked';

    /** J4 (D-151). */
    public const MAX_PER_MENTOR = 5;

    public const MAX_PER_ORGANISATION = 50;

    public const VALID_DAYS = 14;

    protected $fillable = ['organisation_id', 'user_id', 'status', 'invited_by', 'invited_at', 'expires_at', 'show_on_profile'];

    protected function casts(): array
    {
        return [
            'invited_at' => 'datetime',
            'expires_at' => 'datetime',
            'responded_at' => 'datetime',
            'ended_at' => 'datetime',
            'show_on_profile' => 'boolean',
        ];
    }

    /** Invited and not yet expired, or active: what counts towards the limits. @param Builder<self> $query */
    public function scopeHeld(Builder $query): void
    {
        $query->where(fn ($q) => $q->where('status', self::ACTIVE)
            ->orWhere(fn ($i) => $i->where('status', self::INVITED)->where('expires_at', '>', now())));
    }

    /** @return BelongsTo<Organisation, $this> */
    public function organisation(): BelongsTo
    {
        return $this->belongsTo(Organisation::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isOpenInvitation(): bool
    {
        return $this->status === self::INVITED && $this->expires_at->isFuture();
    }
}
