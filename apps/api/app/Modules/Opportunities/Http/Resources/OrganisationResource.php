<?php

namespace App\Modules\Opportunities\Http\Resources;

use App\Modules\Documents\Models\Document;
use App\Modules\Opportunities\Models\Organisation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** An organisation as its members see it (M3.1). `my_role` is set by the controller. @mixin Organisation */
class OrganisationResource extends JsonResource
{
    public ?string $myRole = null;

    public function withRole(?string $role): static
    {
        $this->myRole = $role;

        return $this;
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var Organisation $o */
        $o = $this->resource;
        $logo = $o->logo;

        return [
            'id' => $o->id,
            'name' => $o->name,
            'type' => $o->type,
            'description' => $o->description,
            'industry' => $o->industry ? ['id' => $o->industry->id, 'name' => $o->industry->name] : null,
            'province' => $o->province ? ['id' => $o->province->id, 'name' => $o->province->name] : null,
            'town' => $o->town,
            'website' => $o->website,
            'contact_email' => $o->contact_email,
            'contact_phone' => $o->contact_phone,
            'logo' => match (true) {
                $logo === null || $logo->deleted_at !== null => null,
                $logo->isUsable() => ['status' => 'ready', 'url' => url("/api/v1/organisations/{$o->id}/logo").'?v='.substr($logo->id, 0, 8)],
                $logo->scan_status === Document::PENDING => ['status' => 'checking', 'url' => null],
                $logo->scan_status === Document::FAILED => ['status' => 'failed', 'url' => null], // could not be checked: upload again
                default => ['status' => 'rejected', 'url' => null], // failed the security check
            },
            // M3.2: "verified" only while the verification is current.
            'verification' => [
                'status' => $o->verification_status === Organisation::VERIFIED && ! $o->isVerified() ? Organisation::EXPIRED : $o->verification_status,
                'verified_at' => $o->isVerified() ? $o->verified_at?->toIso8601ZuluString() : null,
                'expires_at' => $o->verification_expires_at?->toIso8601ZuluString(),
            ],
            // M3.6: suspended by YTP moderation (hidden from the public, cannot publish or receive applications).
            'suspended' => $o->isSuspended(),
            'my_role' => $this->myRole,
            'created_at' => $o->created_at->toIso8601ZuluString(),
        ];
    }
}
