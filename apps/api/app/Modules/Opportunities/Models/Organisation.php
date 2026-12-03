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

    protected $fillable = ['name', 'type', 'description', 'industry_id', 'province_id', 'town', 'website', 'contact_email', 'contact_phone'];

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
