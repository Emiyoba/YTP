<?php

namespace App\Modules\Opportunities\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * An invitation to join an organisation, addressed to an email address. It is accepted by the person
 * signed in with that (verified) address; no token travels by email.
 *
 * @property string $id
 * @property string $organisation_id
 * @property string $email
 * @property string $role
 * @property ?string $invited_by
 * @property Carbon $expires_at
 * @property ?Carbon $accepted_at
 * @property ?Carbon $declined_at
 * @property ?Carbon $revoked_at
 * @property Carbon $created_at
 */
class OrganisationInvitation extends Model
{
    use HasUuids;

    public const VALID_DAYS = 14;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'accepted_at' => 'datetime', 'declined_at' => 'datetime', 'revoked_at' => 'datetime'];
    }

    /** Not accepted, declined or revoked (it may have expired). @param Builder<self> $query */
    public function scopeOpen(Builder $query): void
    {
        $query->whereNull('accepted_at')->whereNull('declined_at')->whereNull('revoked_at');
    }

    /** Open and not expired. @param Builder<self> $query */
    public function scopePending(Builder $query): void
    {
        $query->open()->where('expires_at', '>', now());
    }

    /** @return BelongsTo<Organisation, $this> */
    public function organisation(): BelongsTo
    {
        return $this->belongsTo(Organisation::class);
    }

    /** @return BelongsTo<User, $this> */
    public function inviter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'invited_by');
    }
}
