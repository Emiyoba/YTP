<?php

namespace App\Modules\Talent\Http\Resources;

use App\Modules\Talent\Models\TalentLanguage;
use App\Modules\Talent\Moderation\Services\TalentContentVisibility;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The owner's language entry: reference or custom, presented the same way,
 * self-declared (D-065, D-066). `catalogue_match` lets the user choose to link.
 *
 * @mixin TalentLanguage
 */
class TalentLanguageResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var TalentLanguage $l */
        $l = $this->resource;
        $l->loadMissing('language');
        $match = $l->language_id === null ? TalentLanguage::referenceMatching((string) $l->custom_key) : null;

        return [
            'id' => $l->id,
            'name' => $l->language?->name ?? $l->custom_name,
            'source' => $l->language_id !== null ? 'catalogue' : 'custom',
            'language' => $l->language ? ['id' => $l->language->id, 'name' => $l->language->name, 'active' => $l->language->isActive()] : null,
            'custom_name' => $l->custom_name,
            'catalogue_match' => $match ? ['id' => $match->id, 'name' => $match->name] : null,
            'mode' => $l->mode,
            'level' => $l->level,
            'written' => $l->written,
            'is_first_language' => $l->is_first_language,
            'position' => $l->position,
            'verification' => VerificationLabel::for('self_declared'),
            // Owner-only moderation status; never the restriction reason (D-077).
            'moderation' => app(TalentContentVisibility::class)->ownerStatus($l),
            'updated_at' => $l->updated_at?->toIso8601ZuluString(),
        ];
    }
}
