<?php

namespace App\Modules\Credits\Models;

use App\Modules\Payments\Support\Money;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One price of a package in one currency (M4.4, D-120). Never edited: a new price ends the old one.
 *
 * @property string $id
 * @property string $package_id
 * @property string $currency
 * @property int $amount
 * @property Carbon $valid_from
 * @property ?Carbon $valid_until
 * @property ?string $set_by
 */
class CreditPackagePrice extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['amount' => 'integer', 'valid_from' => 'datetime', 'valid_until' => 'datetime'];
    }

    public function money(): Money
    {
        return new Money($this->amount, $this->currency);
    }
}
