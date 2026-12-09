<?php

namespace App\Modules\Entitlements\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One feature an agreement covers, and the value its organisations get (M5a §1.2).
 *
 * @property string $agreement_id
 * @property string $feature
 * @property int $value
 */
class PartnerAgreementTerm extends Model
{
    public $timestamps = false;

    public $incrementing = false;

    protected $primaryKey = null;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['value' => 'integer'];
    }

    public function definition(): BelongsTo
    {
        return $this->belongsTo(EntitlementDefinition::class, 'feature', 'code');
    }
}
