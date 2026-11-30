<?php

namespace App\Modules\Talent\Http\Resources;

use App\Modules\Talent\Models\TalentLink;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** The owner's profile link (D-084). @mixin TalentLink */
class LinkResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var TalentLink $l */
        $l = $this->resource;

        return [
            'id' => $l->id,
            'kind' => $l->kind,
            'label' => $l->label,
            'url' => $l->url,
            'position' => $l->position,
            'updated_at' => $l->updated_at?->toIso8601ZuluString(),
        ];
    }
}
