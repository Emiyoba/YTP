<?php

namespace App\Modules\Entitlements\Services;

use App\Modules\Entitlements\Models\EntitlementGrant;
use App\Modules\Entitlements\Models\PartnerAgreement;
use Illuminate\Support\Collection;

/**
 * M8.9 (S8, X27): what other modules may know about partner agreements as sponsors, without reading grants or
 * agreements themselves (M5a §1). Partner name, reference and status only, never the terms, contacts or notes.
 */
class Sponsors
{
    /** @var array<string, ?array{id: string, reference: string, partner_name: string, status: string, active: bool}> */
    private array $seen = [];

    /**
     * Approved agreements in force that cover the organisation now (through an approved, unrevoked grant).
     *
     * @return Collection<int, array{id: string, partner_name: string, ends_at: string}>
     */
    public function covering(string $organisationId): Collection
    {
        return PartnerAgreement::query()->where('status', PartnerAgreement::APPROVED)->where('starts_at', '<=', now())->where('ends_at', '>', now())
            ->whereIn('id', EntitlementGrant::query()->where('organisation_id', $organisationId)->where('status', EntitlementGrant::APPROVED)
                ->whereNull('revoked_at')->where('ends_at', '>', now())->whereNotNull('agreement_id')->select('agreement_id'))
            ->orderBy('partner_name')->get()
            ->map(fn (PartnerAgreement $a) => ['id' => $a->id, 'partner_name' => $a->partner_name, 'ends_at' => $a->ends_at->toIso8601ZuluString()])
            ->values();
    }

    /** @return ?array{id: string, reference: string, partner_name: string, status: string, active: bool} */
    public function brief(?string $agreementId): ?array
    {
        if ($agreementId === null) {
            return null;
        }
        if (! array_key_exists($agreementId, $this->seen)) {
            $a = PartnerAgreement::find($agreementId);
            $this->seen[$agreementId] = $a === null ? null : [
                'id' => $a->id, 'reference' => $a->reference, 'partner_name' => $a->partner_name, 'status' => $a->status,
                'active' => $a->status === PartnerAgreement::APPROVED && $a->ends_at->isFuture(),
            ];
        }

        return $this->seen[$agreementId];
    }
}
