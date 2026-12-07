<?php

namespace App\Modules\Credits\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * One credits movement (M4.3, D-119), whose entries add up to zero. Never changed or deleted.
 *
 * @property string $id
 * @property string $type
 * @property string $reason
 * @property string $source_type
 * @property string $source_id
 * @property string $idempotency_key
 * @property ?string $reverses_journal_id
 * @property ?string $actor_id
 * @property Carbon $created_at
 */
class CreditJournal extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    /** Credits issued after a confirmed payment. */
    public const PURCHASE = 'purchase';

    /** Credits granted through an approved programme (two-person approval, F14). */
    public const AWARD = 'award';

    /** Credits spent on a service. */
    public const USE = 'use';

    /** Spent credits given back because a service was not delivered. */
    public const REFUND = 'refund';

    /** The correction of an earlier movement (it points to it). */
    public const REVERSAL = 'reversal';

    /** A controlled correction by staff (two-person approval). */
    public const ADJUSTMENT = 'adjustment';

    public const TYPES = [self::PURCHASE, self::AWARD, self::USE, self::REFUND, self::REVERSAL, self::ADJUSTMENT];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    /** @return HasMany<CreditEntry, $this> */
    public function entries(): HasMany
    {
        return $this->hasMany(CreditEntry::class, 'journal_id');
    }
}
