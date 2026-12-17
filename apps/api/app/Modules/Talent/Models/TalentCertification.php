<?php

namespace App\Modules\Talent\Models;

use App\Modules\Documents\Models\TalentEvidence;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A certification (D-048). Optional for profile completion. Always
 * self-declared in M2 (D-051), except a certificate issued through YTP (M8.8 L8), which is verified and can only be
 * removed. The credential URL is never fetched.
 *
 * @property string $id
 * @property string $user_id
 * @property string $name
 * @property string $issuer
 * @property ?Carbon $issued_on
 * @property ?Carbon $expires_on
 * @property ?string $credential_id
 * @property ?string $credential_url
 * @property int $position
 * @property string $verification_status
 * @property string $source
 * @property ?string $learning_certificate_id
 */
class TalentCertification extends Model
{
    use HasUuids;

    public const MAX_PER_USER = 50;

    /** M8.8 (L8): a certificate issued through YTP; every other row is self-declared (D-051). */
    public const SOURCE_YTP = 'ytp_learning';

    protected $fillable = ['name', 'issuer', 'issued_on', 'expires_on', 'credential_id', 'credential_url'];

    protected function casts(): array
    {
        return ['issued_on' => 'date', 'expires_on' => 'date', 'position' => 'integer'];
    }

    /** Expired when the expiry month has passed (a date fact only, D-048). */
    public function isExpired(?Carbon $today = null): bool
    {
        $today ??= now('Africa/Lusaka');

        return $this->expires_on !== null && $this->expires_on->copy()->endOfMonth()->lt($today->copy()->startOfDay());
    }

    /** @return HasMany<TalentEvidence, $this> supporting documents attached to this record (6.3) */
    public function evidence(): HasMany
    {
        return $this->hasMany(TalentEvidence::class, 'record_id')->where('record_type', 'certification')->orderBy('created_at');
    }
}
