<?php

namespace App\Modules\Payments\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A successful payment waiting to be fulfilled (M4.4, D-120), written in the same transaction as
 * the success so it is never lost.
 *
 * @property string $id
 * @property string $payment_id
 * @property int $attempts
 * @property ?string $last_error
 * @property ?string $outcome
 * @property ?Carbon $processed_at
 * @property Carbon $created_at
 */
class PaymentOutbox extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    protected $table = 'payment_outbox';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['attempts' => 'integer', 'processed_at' => 'datetime', 'created_at' => 'datetime'];
    }

    /** @return BelongsTo<Payment, $this> */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }
}
