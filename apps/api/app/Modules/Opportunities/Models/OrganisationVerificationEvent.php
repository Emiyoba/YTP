<?php

namespace App\Modules\Opportunities\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One change of an organisation's verification status (M3.2): who, when, why. Append-only.
 *
 * @property string $id
 * @property string $organisation_id
 * @property ?string $request_id
 * @property string $from_status
 * @property string $to_status
 * @property ?string $actor_id
 * @property ?string $reason
 * @property Carbon $created_at
 */
class OrganisationVerificationEvent extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    protected $guarded = [];

    /** @return BelongsTo<User, $this> */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
