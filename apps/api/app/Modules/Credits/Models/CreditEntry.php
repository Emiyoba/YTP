<?php

namespace App\Modules\Credits\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One line of a credits journal (M4.3, D-119). `balance_after` is set by the database.
 *
 * @property string $id
 * @property string $journal_id
 * @property string $account_id
 * @property int $amount
 * @property int $balance_after
 * @property Carbon $created_at
 */
class CreditEntry extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['amount' => 'integer', 'balance_after' => 'integer', 'created_at' => 'datetime'];
    }

    /** @return BelongsTo<CreditJournal, $this> */
    public function journal(): BelongsTo
    {
        return $this->belongsTo(CreditJournal::class, 'journal_id');
    }

    /** @return BelongsTo<CreditAccount, $this> */
    public function account(): BelongsTo
    {
        return $this->belongsTo(CreditAccount::class, 'account_id');
    }
}
