<?php

namespace App\Modules\Opportunities\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A person's membership of an organisation: owner (manages everything) or recruiter.
 *
 * @property string $id
 * @property string $organisation_id
 * @property string $user_id
 * @property string $role
 * @property ?string $invited_by
 * @property Carbon $joined_at
 */
class OrganisationMember extends Model
{
    use HasUuids;

    public const OWNER = 'owner';

    public const RECRUITER = 'recruiter';

    public const ROLES = [self::OWNER, self::RECRUITER];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['joined_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Organisation, $this> */
    public function organisation(): BelongsTo
    {
        return $this->belongsTo(Organisation::class);
    }

    public function isOwner(): bool
    {
        return $this->role === self::OWNER;
    }
}
