<?php

namespace App\Modules\Finance\Models;

use App\Modules\Credits\Models\CreditPackage;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A request for a new credit package or a change to one (M4.8, D-124; F7, P1–P6). Approved by someone
 * other than the requester; approval creates the package or the new prices at once.
 *
 * @property string $id
 * @property string $kind
 * @property ?string $package_id
 * @property ?string $code
 * @property ?string $name
 * @property ?int $credits
 * @property ?int $zmw_amount
 * @property ?int $usd_amount
 * @property bool $put_on_sale
 * @property string $note
 * @property string $status
 * @property ?string $requested_by
 * @property ?string $decided_by
 * @property ?Carbon $decided_at
 * @property ?string $decision_note
 * @property ?string $base_zmw_price_id
 * @property ?string $base_usd_price_id
 * @property ?string $new_zmw_price_id
 * @property ?string $new_usd_price_id
 * @property Carbon $created_at
 */
class CreditPriceRequest extends Model
{
    use HasUuids;

    public const NEW_PACKAGE = 'new_package';

    public const CHANGE = 'change';

    public const REQUESTED = 'requested';

    public const APPROVED = 'approved';

    public const REJECTED = 'rejected';

    public const CANCELLED = 'cancelled';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'credits' => 'integer', 'zmw_amount' => 'integer', 'usd_amount' => 'integer',
            'put_on_sale' => 'boolean', 'decided_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<CreditPackage, $this> */
    public function package(): BelongsTo
    {
        return $this->belongsTo(CreditPackage::class, 'package_id');
    }
}
