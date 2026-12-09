<?php

namespace App\Modules\Entitlements\Models;

use App\Modules\Opportunities\Models\Organisation;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * What an account holds beyond the free default, and why (M5a, D-139). Never edited: decided once,
 * revoked once. Read only through App\Modules\Entitlements\Services\Entitlements by other modules.
 *
 * @property string $id
 * @property string $feature
 * @property ?string $organisation_id
 * @property ?string $user_id
 * @property string $source
 * @property int $value
 * @property Carbon $starts_at
 * @property Carbon $ends_at
 * @property string $reason
 * @property ?string $agreement_id
 * @property ?string $request_id
 * @property string $status
 * @property ?string $requested_by
 * @property ?string $decided_by
 * @property ?Carbon $decided_at
 * @property ?string $decision_note
 * @property ?Carbon $revoked_at
 * @property ?string $revoked_by
 * @property ?string $revoke_reason
 * @property Carbon $created_at
 */
class EntitlementGrant extends Model
{
    use HasUuids;

    public const SPONSORED = 'sponsored';

    public const COMPLIMENTARY = 'complimentary';

    public const STAFF_CORRECTION = 'staff_correction';

    public const SOURCES = [self::SPONSORED, self::COMPLIMENTARY, self::STAFF_CORRECTION];

    public const REQUESTED = 'requested';

    public const APPROVED = 'approved';

    public const REJECTED = 'rejected';

    public const CANCELLED = 'cancelled';

    /** E3: the longest grant. */
    public const MAX_MONTHS = 12;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'value' => 'integer', 'starts_at' => 'datetime', 'ends_at' => 'datetime',
            'decided_at' => 'datetime', 'revoked_at' => 'datetime',
        ];
    }

    public function definition(): BelongsTo
    {
        return $this->belongsTo(EntitlementDefinition::class, 'feature', 'code');
    }

    public function agreement(): BelongsTo
    {
        return $this->belongsTo(PartnerAgreement::class, 'agreement_id');
    }

    public function organisation(): BelongsTo
    {
        return $this->belongsTo(Organisation::class);
    }

    /** Approved, started, not ended and not revoked (its agreement's cancellation revokes it). */
    public function scopeCurrent(Builder $q, ?Carbon $at = null): Builder
    {
        $at ??= now();

        return $q->where('status', self::APPROVED)->whereNull('revoked_at')
            ->where('starts_at', '<=', $at)->where('ends_at', '>', $at);
    }

    /** When it stopped giving anything: revoked, or reached its end. */
    public function endedAt(): Carbon
    {
        return $this->revoked_at !== null && $this->revoked_at->lt($this->ends_at) ? $this->revoked_at : $this->ends_at;
    }
}
