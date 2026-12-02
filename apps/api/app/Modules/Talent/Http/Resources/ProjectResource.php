<?php

namespace App\Modules\Talent\Http\Resources;

use App\Modules\Documents\Http\Resources\EvidenceResource;
use App\Modules\Talent\Models\TalentProject;
use App\Modules\Talent\Support\MonthDate;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** The owner's project record (D-084). @mixin TalentProject */
class ProjectResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var TalentProject $p */
        $p = $this->resource;

        return [
            'id' => $p->id,
            'type' => $p->type,
            'title' => $p->title,
            'role' => $p->role,
            'description' => $p->description,
            'start_date' => MonthDate::format($p->start_date),
            'end_date' => MonthDate::format($p->end_date),
            'url' => $p->url,
            'position' => $p->position,
            'updated_at' => $p->updated_at?->toIso8601ZuluString(),
            // Supporting documents (6.3): shown to the owner only; never storage keys or hashes.
            'evidence' => EvidenceResource::collection($p->loadMissing('evidence.document')->evidence),
        ];
    }
}
