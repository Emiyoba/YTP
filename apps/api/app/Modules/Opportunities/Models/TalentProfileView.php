<?php

namespace App\Modules\Opportunities\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * An opening of a young person's profile by a member of an organisation (M3.7). The young person
 * sees the organisation's name and the date, never who in the organisation opened it (append-only).
 *
 * @property string $id
 * @property string $organisation_id
 * @property string $subject_user_id
 * @property ?string $viewer_id
 * @property Carbon $created_at
 */
class TalentProfileView extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    protected $guarded = [];

    /** @return BelongsTo<Organisation, $this> */
    public function organisation(): BelongsTo
    {
        return $this->belongsTo(Organisation::class);
    }
}
