<?php

namespace App\Modules\Payments\Models;

use App\Models\User;
use App\Modules\Payments\Support\Money;
use App\Modules\Payments\Support\PaymentStatus;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * One request to collect money (M4.2, D-118). Only a pending payment moves, to a final status; a
 * final payment never changes, and payments are never deleted (database guard).
 *
 * @property string $id
 * @property ?string $user_id
 * @property string $reference
 * @property string $purpose
 * @property int $amount
 * @property string $currency
 * @property string $provider
 * @property ?string $provider_reference
 * @property PaymentStatus $status
 * @property string $idempotency_key
 * @property ?string $error_code
 * @property ?string $flag_reason
 * @property ?Carbon $flagged_at
 * @property array<string, mixed> $details
 * @property Carbon $expires_at
 * @property ?Carbon $succeeded_at
 * @property ?Carbon $failed_at
 * @property ?Carbon $cancelled_at
 * @property ?Carbon $expired_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class Payment extends Model
{
    use HasUuids;

    public const CREDIT_PURCHASE = 'credit_purchase';

    public const PURPOSES = [self::CREDIT_PURCHASE];

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'status' => PaymentStatus::class,
            'details' => 'array',
            'flagged_at' => 'datetime',
            'expires_at' => 'datetime',
            'succeeded_at' => 'datetime',
            'failed_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'expired_at' => 'datetime',
        ];
    }

    public function money(): Money
    {
        return new Money($this->amount, $this->currency);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<PaymentEvent, $this> */
    public function events(): HasMany
    {
        return $this->hasMany(PaymentEvent::class)->orderBy('created_at')->orderBy('id');
    }
}
