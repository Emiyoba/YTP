<?php

namespace App\Modules\Entitlements\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A signed agreement with a partner (M5a §1.2, D-139): requested by one finance officer, approved by
 * another; its approval covers the sponsored grants made under it, within its terms (E8).
 *
 * @property string $id
 * @property string $reference
 * @property string $partner_name
 * @property Carbon $starts_at
 * @property Carbon $ends_at
 * @property int $max_organisations
 * @property ?string $contact_name
 * @property ?string $contact_email
 * @property string $notes
 * @property string $status
 * @property ?string $requested_by
 * @property ?string $decided_by
 * @property ?Carbon $decided_at
 * @property ?string $decision_note
 * @property ?string $cancel_requested_by
 * @property ?Carbon $cancel_requested_at
 * @property ?string $cancel_reason
 * @property ?string $cancelled_by
 * @property ?Carbon $cancelled_at
 * @property Carbon $created_at
 */
class PartnerAgreement extends Model
{
    use HasUuids;

    public const REQUESTED = 'requested';

    public const APPROVED = 'approved';

    public const REJECTED = 'rejected';

    public const WITHDRAWN = 'withdrawn';

    public const CANCELLED = 'cancelled';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime', 'ends_at' => 'datetime', 'max_organisations' => 'integer',
            'decided_at' => 'datetime', 'cancel_requested_at' => 'datetime', 'cancelled_at' => 'datetime',
        ];
    }

    public function terms(): HasMany
    {
        return $this->hasMany(PartnerAgreementTerm::class, 'agreement_id');
    }

    public function grants(): HasMany
    {
        return $this->hasMany(EntitlementGrant::class, 'agreement_id');
    }

    /** Approved, not cancelled, and running now. */
    public function isRunning(): bool
    {
        return $this->status === self::APPROVED && $this->starts_at->lte(now()) && $this->ends_at->gt(now());
    }

    /** Approved and not ended, cancelled or being cancelled: organisations may be added. */
    public function acceptsOrganisations(): bool
    {
        return $this->status === self::APPROVED && $this->cancel_requested_at === null && $this->ends_at->gt(now());
    }
}
