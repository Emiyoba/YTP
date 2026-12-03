<?php

namespace App\Modules\Opportunities\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One status change of an application (M3.5): who (applicant, organisation or system) and when.
 *
 * @property string $id
 * @property string $application_id
 * @property ?string $from_status
 * @property string $to_status
 * @property string $actor_kind
 * @property ?string $actor_id
 * @property Carbon $created_at
 */
class ApplicationEvent extends Model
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
