<?php

namespace App\Modules\Talent\Http\Resources;

use App\Modules\Documents\Http\Resources\EvidenceResource;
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
            'verification' => VerificationLabel::for($c->verification_status),
            'updated_at' => $c->updated_at?->toIso8601ZuluString(),
            // Supporting documents (6.3): shown to the owner only; never storage keys or hashes.
            'evidence' => EvidenceResource::collection($c->loadMissing('evidence.document')->evidence),
        ];
    }
}
