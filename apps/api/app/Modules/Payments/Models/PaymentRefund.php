<?php

namespace App\Modules\Payments\Models;

use App\Modules\Payments\Support\Money;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A refund of a payment error, or a provider reversal (M4.4, D-120; F5). Credits are
 * non-refundable: these exist only for YTP's or the provider's errors.
 *
 * @property string $id
 * @property string $payment_id
 * @property string $kind
 * @property string $reason
 * @property string $note
 * @property int $amount
 * @property string $currency
 * @property string $status
 * @property ?string $provider_refund_reference
 * @property ?string $error_code
 * @property ?string $requested_by
 * @property ?string $decided_by
 * @property ?Carbon $decided_at
 * @property ?string $decision_note
 * @property ?string $credit_reversal_journal_id
 * @property int $credits_reversed
 * @property int $credits_shortfall
 * @property ?Carbon $settled_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class PaymentRefund extends Model
{
    use HasUuids;

    public const ERROR_REFUND = 'error_refund';

    public const PROVIDER_REVERSAL = 'provider_reversal';

    /** Why money is given back: only errors (F5). */
    public const ERROR_REASONS = ['double_charge', 'not_delivered', 'unauthorised'];

    public const CHARGEBACK = 'chargeback';

    public const REQUESTED = 'requested';

    public const REJECTED = 'rejected';

    public const PENDING = 'pending';

    public const SUCCEEDED = 'succeeded';

    public const FAILED = 'failed';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'credits_reversed' => 'integer',
            'credits_shortfall' => 'integer',
            'decided_at' => 'datetime',
            'settled_at' => 'datetime',
        ];
    }

    public function money(): Money
    {
        return new Money($this->amount, $this->currency);
    }

    /** @return BelongsTo<Payment, $this> */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }
}
