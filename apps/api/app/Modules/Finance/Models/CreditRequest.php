<?php

namespace App\Modules\Finance\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A request for a credit award or a manual adjustment (M4.5, D-121; F7, F14). Approved by someone
 * other than the requester; approval writes the ledger journal.
 *
 * @property string $id
 * @property string $kind
 * @property ?string $user_id
 * @property int $credits
 * @property string $note
 * @property ?string $related_reference
 * @property string $status
 * @property ?string $requested_by
 * @property ?string $decided_by
 * @property ?Carbon $decided_at
 * @property ?string $decision_note
 * @property ?string $journal_id
 * @property Carbon $created_at
 */
class CreditRequest extends Model
{
    use HasUuids;

    public const AWARD = 'award';

    public const ADJUSTMENT = 'adjustment';

    public const REQUESTED = 'requested';

    public const APPROVED = 'approved';

    public const REJECTED = 'rejected';

    public const CANCELLED = 'cancelled';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['credits' => 'integer', 'decided_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
