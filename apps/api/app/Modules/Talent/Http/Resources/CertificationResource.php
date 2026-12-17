<?php

namespace App\Modules\Talent\Http\Resources;

use App\Modules\Documents\Http\Resources\EvidenceResource;
use App\Modules\Learning\Services\Certificates;
use App\Modules\Talent\Models\TalentCertification;
use App\Modules\Talent\Support\MonthDate;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** The owner's certification. @mixin TalentCertification */
class CertificationResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var TalentCertification $c */
        $c = $this->resource;
        $ytp = $c->source === TalentCertification::SOURCE_YTP;

        return [
            'id' => $c->id,
            'name' => $c->name,
            'issuer' => $c->issuer,
            'issued_on' => MonthDate::format($c->issued_on),
            'expires_on' => MonthDate::format($c->expires_on),
            // A date fact only: nothing about authenticity (D-048).
            'is_expired' => $c->isExpired(),
            'credential_id' => $c->credential_id,
            'credential_url' => $c->credential_url,
            'position' => $c->position,
            'verification' => $ytp ? ['status' => 'verified', 'label' => 'Issued through YTP, verifiable'] : VerificationLabel::for($c->verification_status),
            // M8.8 (L8): a YTP certificate can only be removed; it links to its public verification page.
            'source' => $c->source,
            'verify_url' => $ytp && $c->credential_id !== null ? Certificates::verifyUrl($c->credential_id) : null,
            'updated_at' => $c->updated_at?->toIso8601ZuluString(),
            // Supporting documents (6.3): shown to the owner only; never storage keys or hashes.
            'evidence' => EvidenceResource::collection($c->loadMissing('evidence.document')->evidence),
        ];
    }
}
