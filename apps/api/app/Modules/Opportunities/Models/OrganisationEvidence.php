<?php

namespace App\Modules\Opportunities\Models;

use App\Modules\Documents\Models\Document;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * An evidence file for organisation verification (M3.2): one scanned document of a given kind,
 * uploaded by an owner. Opened only by the organisation's owners and by reviewers.
 *
 * @property string $id
 * @property string $organisation_id
 * @property string $document_id
 * @property string $kind
 * @property ?string $uploaded_by
 * @property Carbon $created_at
 */
class OrganisationEvidence extends Model
{
    use HasUuids;

    protected $table = 'organisation_evidence';

    protected $guarded = [];

    /** Evidence files per organisation. */
    public const MAX_PER_ORGANISATION = 8;

    /** Kinds and their labels (the checklist, D-102 item D1). */
    public const KINDS = [
        'pacra_certificate' => 'PACRA certificate of incorporation or registration',
        'zra_tpin' => 'ZRA TPIN certificate',
        'ngo_registration' => 'NGO Registration Board certificate, or Registrar of Societies certificate',
        'official_letter' => 'Official letter on letterhead from an authorised officer',
        'education_registration' => 'Registration with the relevant authority (for example HEA or TEVETA), or a ministry letter',
        'trading_licence_or_tpin' => 'Council trading licence or ZRA TPIN certificate',
        'reference' => 'A reference letter for the business',
        'other' => 'Other supporting document',
    ];

    /** Required kinds by organisation type. `other` is always allowed as well. */
    public const REQUIRED = [
        'company' => ['pacra_certificate', 'zra_tpin'],
        'ngo' => ['ngo_registration'],
        'government' => ['official_letter'],
        'education' => ['education_registration'],
        'informal' => ['trading_licence_or_tpin', 'reference'],
    ];

    /** @return list<string> */
    public static function allowedKinds(string $type): array
    {
        return [...(self::REQUIRED[$type] ?? []), 'other'];
    }

    /** @return BelongsTo<Document, $this> */
    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }

    /** @return BelongsTo<Organisation, $this> */
    public function organisation(): BelongsTo
    {
        return $this->belongsTo(Organisation::class);
    }
}
