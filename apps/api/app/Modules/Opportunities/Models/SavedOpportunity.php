<?php

namespace App\Modules\Opportunities\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A young person's bookmark of a posting (M3.4). Private to them; never shown to the organisation.
 *
 * @property string $id
 * @property string $user_id
 * @property string $posting_id
 * @property Carbon $created_at
 */
class SavedOpportunity extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    public const MAX_PER_USER = 100;

    protected $guarded = [];

    /** @return BelongsTo<Posting, $this> */
    public function posting(): BelongsTo
    {
        return $this->belongsTo(Posting::class);
    }
}
