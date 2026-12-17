<?php

namespace App\Modules\Learning\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * A certificate or record of completion (M8.8, D-253). It keeps the text it was issued with (L4); triggers allow only
 * the revoke, restore, replace, appeal and tombstone moves (L10, L11, L15).
 *
 * @property string $id
 * @property string $kind
 * @property string $reference
 * @property ?string $user_id
 * @property ?string $enrolment_id
 * @property ?string $course_id
 * @property ?string $version_id
 * @property ?string $replaces_id
 * @property ?string $holder_name
 * @property string $course_title
 * @property int $version_no
 * @property string $provider_name
 * @property Carbon $issued_at
 * @property string $status
 * @property ?Carbon $revoked_at
 * @property ?string $revoked_by
 * @property ?string $revocation_reason
 * @property ?string $appeal_text
 * @property ?Carbon $appealed_at
 * @property ?string $appeal_decided_by
 * @property ?Carbon $appeal_decided_at
 * @property ?string $appeal_outcome
 * @property ?string $appeal_reason
 * @property-read ?User $user
 * @property-read ?LearningCertificate $successor
 */
class LearningCertificate extends Model
{
    use HasUuids;

    public const CERTIFICATE = 'certificate';

    public const RECORD = 'record';

    public const VALID = 'valid';

    public const REVOKED = 'revoked';

    public const REPLACED = 'replaced';

    /** L5: 32 characters without look-alikes (no 0, 1, I or O). */
    public const ALPHABET = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ';

    protected $fillable = [
        'kind', 'reference', 'user_id', 'enrolment_id', 'course_id', 'version_id', 'replaces_id', 'holder_name', 'course_title',
        'version_no', 'provider_name', 'issued_at', 'status', 'revoked_at', 'revoked_by', 'revocation_reason', 'appeal_text',
        'appealed_at', 'appeal_decided_by', 'appeal_decided_at', 'appeal_outcome', 'appeal_reason',
    ];

    protected function casts(): array
    {
        return [
            'version_no' => 'integer', 'issued_at' => 'datetime', 'revoked_at' => 'datetime', 'appealed_at' => 'datetime',
            'appeal_decided_at' => 'datetime',
        ];
    }

    /** "YTP-ABCD-EFGH-JKLM-NPQR": the reference as printed (L5). */
    public static function display(string $reference): string
    {
        return 'YTP-'.implode('-', str_split(substr($reference, 4), 4));
    }

    /** The stored form of a typed reference: spaces and dashes dropped, upper case. */
    public static function normalise(string $typed): string
    {
        $plain = strtoupper(preg_replace('/[\s\-]/', '', $typed) ?? '');

        return str_starts_with($plain, 'YTP') ? 'YTP-'.substr($plain, 3) : $plain;
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<LearningCertificate, $this> */
    public function predecessor(): BelongsTo
    {
        return $this->belongsTo(self::class, 'replaces_id');
    }

    /** @return HasOne<LearningCertificate, $this> the reissue that replaced this one */
    public function successor(): HasOne
    {
        return $this->hasOne(self::class, 'replaces_id');
    }

    /** @return HasMany<LearningCertificateEvent, $this> */
    public function events(): HasMany
    {
        return $this->hasMany(LearningCertificateEvent::class, 'certificate_id')->orderBy('created_at');
    }
}
