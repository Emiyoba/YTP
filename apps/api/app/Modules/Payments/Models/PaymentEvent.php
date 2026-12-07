<?php

namespace App\Modules\Payments\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One entry in a payment's append-only history (M4.2, D-118). A provider event id is recorded once.
 *
 * @property string $id
 * @property string $payment_id
 * @property string $type
 * @property ?string $to_status
 * @property string $provider
 * @property ?string $provider_event_id
 * @property array<string, mixed> $data
 * @property ?string $actor_id
 * @property Carbon $created_at
 */
class PaymentEvent extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    public const INITIATED = 'initiated';

    public const GATEWAY_RESPONSE = 'gateway_response';

    public const GATEWAY_ERROR = 'gateway_error';

    public const VERIFICATION = 'verification';

    public const CALLBACK = 'callback';

    public const STATUS_CHANGED = 'status_changed';

    public const FLAGGED = 'flagged';

    public const FULFILLED = 'fulfilled';

    public const REFUND_REQUESTED = 'refund_requested';

    public const REFUND_DECIDED = 'refund_decided';

    public const REFUND_SETTLED = 'refund_settled';

    public const PROVIDER_REVERSAL = 'provider_reversal';

    /** A provider message that arrived after the payment was final: recorded, changes nothing. */
    public const IGNORED = 'ignored';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['data' => 'array', 'created_at' => 'datetime'];
    }

    /** @return BelongsTo<Payment, $this> */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }
}
