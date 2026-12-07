<?php

namespace App\Modules\Credits\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A credit package, for example "50 credits" (M4.4, D-120). Its prices are fixed per currency and
 * versioned (F2, F3); M4 uses test packages only.
 *
 * @property string $id
 * @property string $code
 * @property string $name
 * @property int $credits
 * @property bool $active
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class CreditPackage extends Model
{
    use HasUuids;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['credits' => 'integer', 'active' => 'boolean'];
    }

    /** @return HasMany<CreditPackagePrice, $this> */
    public function prices(): HasMany
    {
        return $this->hasMany(CreditPackagePrice::class, 'package_id');
    }

    public function currentPrice(string $currency): ?CreditPackagePrice
    {
        return $this->prices()->where('currency', $currency)->whereNull('valid_until')->first();
    }
}
