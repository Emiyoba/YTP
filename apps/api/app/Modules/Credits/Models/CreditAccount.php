<?php

namespace App\Modules\Credits\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A credits account (M4.3, D-119): one per person, plus the platform accounts that balance them.
 * The balance changes only when a ledger entry is written (database trigger).
 *
 * @property string $id
 * @property string $kind
 * @property ?string $user_id
 * @property ?string $code
 * @property int $balance
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class CreditAccount extends Model
{
    use HasUuids;

    public const PERSON = 'person';

    public const PLATFORM = 'platform';

    public const SOLD = 'credits_sold';

    public const AWARDED = 'credits_awarded';

    public const USED = 'credits_used';

    public const ADJUSTMENTS = 'adjustments';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['balance' => 'integer'];
    }

    /** @return HasMany<CreditEntry, $this> */
    public function entries(): HasMany
    {
        return $this->hasMany(CreditEntry::class, 'account_id');
    }
}
