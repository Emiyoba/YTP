<?php

namespace App\Modules\Talent\Http\Resources;

use App\Modules\Documents\Http\Resources\EvidenceResource;
use App\Modules\Talent\Models\TalentExperience;
use App\Modules\Talent\Support\MonthDate;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** The owner's experience record (D-084). @mixin TalentExperience */
class ExperienceResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var TalentExperience $e */
        $e = $this->resource;

        return [
            'id' => $e->id,
            'type' => $e->type,
            'title' => $e->title,
            'organisation' => $e->organisation,
            'location' => $e->location,
            'start_date' => MonthDate::format($e->start_date),
            'end_date' => MonthDate::format($e->end_date),
            'is_current' => $e->is_current,
            'description' => $e->description,
            'position' => $e->position,
            'verification' => VerificationLabel::for($e->verification_status),
            'updated_at' => $e->updated_at?->toIso8601ZuluString(),
            // Supporting documents (6.3): shown to the owner only; never storage keys or hashes.
            'evidence' => EvidenceResource::collection($e->loadMissing('evidence.document')->evidence),
        ];
    }
}
