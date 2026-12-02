<?php

namespace App\Modules\Talent\Http\Resources;

use App\Modules\Documents\Http\Resources\EvidenceResource;
use App\Modules\Talent\Models\TalentEducation;
use App\Modules\Talent\Support\MonthDate;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** The owner's education record. @mixin TalentEducation */
class EducationResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var TalentEducation $e */
        $e = $this->resource;
        $e->loadMissing('country');

        return [
            'id' => $e->id,
            'level' => $e->level,
            'institution_name' => $e->institution_name,
            'qualification' => $e->qualification,
            'field_of_study' => $e->field_of_study,
            'country' => $e->country ? [
                'id' => $e->country->id,
                'iso_alpha2' => $e->country->iso_alpha2,
                'name' => $e->country->name,
                'active' => $e->country->isActive(),
            ] : null,
            'location' => $e->location,
            'start_date' => MonthDate::format($e->start_date),
            'end_date' => MonthDate::format($e->end_date),
            'status' => $e->status,
            'grade' => $e->grade,
            'description' => $e->description,
            'position' => $e->position,
            'verification' => VerificationLabel::for($e->verification_status),
            'updated_at' => $e->updated_at?->toIso8601ZuluString(),
            // Supporting documents (6.3): shown to the owner only; never storage keys or hashes.
            'evidence' => EvidenceResource::collection($e->loadMissing('evidence.document')->evidence),
        ];
    }
}
