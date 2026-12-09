<?php

namespace App\Modules\Opportunities\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * An organisation's invitation to a young person to apply to one of its published postings (M3.7).
 * The young person decides; nothing is shared with the organisation unless they apply.
 *
 * @property string $id
 * @property string $organisation_id
 * @property string $posting_id
 * @property string $user_id
 * @property ?string $invited_by
 * @property ?string $message
 * @property string $status
 * @property ?Carbon $responded_at
 * @property Carbon $created_at
 */
class TalentInvitation extends Model
{
    use HasUuids;

    public const SENT = 'sent';

    public const DECLINED = 'declined';

    public const APPLIED = 'applied';

    /** The entitlement that limits invitations (M5a pilot, D-139): 20 in any 24 hours for free. */
    public const FEATURE = 'employer.invitations';

    /** The free default (M3_PLAN §M3.7); the limit itself is read from the entitlements service. */
    public const DAILY_LIMIT = 20;

    public const MAX_MESSAGE = 1000;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['responded_at' => 'datetime'];
    }

    /** @return BelongsTo<Organisation, $this> */
    public function organisation(): BelongsTo
    {
        return $this->belongsTo(Organisation::class);
    }

    /** @return BelongsTo<Posting, $this> */
    public function posting(): BelongsTo
    {
        return $this->belongsTo(Posting::class);
    }
}
