<?php

namespace App\Modules\Opportunities\Models;

use App\Modules\Documents\Models\Document;
use App\Modules\Talent\Models\Industry;
use App\Modules\Talent\Models\Province;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * An employer organisation (M3.1, D-102). Managed by its owners; recruiters belong to it too.
 *
 * @property string $id
 * @property string $name
 * @property string $type
 * @property ?string $description
 * @property ?string $industry_id
 * @property ?string $province_id
 * @property ?string $town
 * @property ?string $website
 * @property string $contact_email
 * @property ?string $contact_phone
 * @property ?string $logo_document_id
 * @property ?string $created_by
 * @property string $verification_status
 * @property ?Carbon $verified_at
 * @property ?Carbon $verification_expires_at
 * @property ?Carbon $suspended_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class Organisation extends Model
{
    use HasUuids;

    public const TYPES = ['company', 'ngo', 'government', 'education', 'informal'];

    /** Members (owners and recruiters) plus open invitations. */
    public const MAX_MEMBERS = 25;

    /** Organisations one person can belong to (also a database guard). */
    public const MAX_PER_USER = 3;

    /** Verification statuses (M3.2). Suspension is set by moderation (M3.6). */
    public const UNVERIFIED = 'unverified';

    public const PENDING = 'pending';

    public const VERIFIED = 'verified';

    public const CHANGES_REQUESTED = 'changes_requested';

    public const REJECTED = 'rejected';

    public const EXPIRED = 'expired';

    public const SUSPENDED = 'suspended';

    public const STATUSES = [self::UNVERIFIED, self::PENDING, self::VERIFIED, self::CHANGES_REQUESTED, self::REJECTED, self::EXPIRED, self::SUSPENDED];

    /** Statuses from which owners may submit a request. */
    public const CAN_SUBMIT = [self::UNVERIFIED, self::CHANGES_REQUESTED, self::REJECTED, self::EXPIRED];

    /** While under review, verified or suspended, the name, the type and the evidence are fixed. */
    public const LOCKED = [self::PENDING, self::VERIFIED, self::SUSPENDED];

    /** A verification lasts 12 months (M3_PLAN §M3.2). */
    public const VERIFICATION_MONTHS = 12;

    protected $fillable = ['name', 'type', 'description', 'industry_id', 'province_id', 'town', 'website', 'contact_email', 'contact_phone'];

    protected $attributes = ['verification_status' => self::UNVERIFIED];

    protected function casts(): array
    {
        return ['verified_at' => 'datetime', 'verification_expires_at' => 'datetime', 'suspended_at' => 'datetime'];
    }

    /** Suspended by moderation (M3.6): hidden from the public, cannot publish or receive applications. */
    public function isSuspended(): bool
    {
        return $this->suspended_at !== null;
    }

    /** Verified and not past its expiry date. */
    public function isVerified(): bool
    {
        return $this->verification_status === self::VERIFIED
            && $this->verification_expires_at !== null && $this->verification_expires_at->isFuture();
    }

    public function isLocked(): bool
    {
        return in_array($this->verification_status, self::LOCKED, true);
    }

    /** @return HasMany<OrganisationEvidence, $this> */
    public function evidence(): HasMany
    {
        return $this->hasMany(OrganisationEvidence::class);
    }

    /** @return HasMany<OrganisationVerificationRequest, $this> */
    public function verificationRequests(): HasMany
    {
        return $this->hasMany(OrganisationVerificationRequest::class);
    }

    /** @return HasMany<OrganisationVerificationEvent, $this> */
    public function verificationEvents(): HasMany
    {
        return $this->hasMany(OrganisationVerificationEvent::class);
    }

    /** @return HasMany<OrganisationMember, $this> */
    public function members(): HasMany
    {
        return $this->hasMany(OrganisationMember::class);
    }

    /** @return HasMany<OrganisationInvitation, $this> */
    public function invitations(): HasMany
    {
        return $this->hasMany(OrganisationInvitation::class);
    }

    /** @return BelongsTo<Industry, $this> */
    public function industry(): BelongsTo
    {
        return $this->belongsTo(Industry::class);
    }

    /** @return BelongsTo<Province, $this> */
    public function province(): BelongsTo
    {
        return $this->belongsTo(Province::class);
    }

    /** @return BelongsTo<Document, $this> */
    public function logo(): BelongsTo
    {
        return $this->belongsTo(Document::class, 'logo_document_id');
    }
}
