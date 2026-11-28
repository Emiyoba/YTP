<?php

namespace App\Modules\Talent\Http\Resources;

use App\Modules\Talent\Models\TalentProfile;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** The owner's own profile. @mixin TalentProfile */
class TalentProfileResource extends JsonResource
{
    public static $wrap = null;

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var TalentProfile $p */
        $p = $this->resource;
        $p->loadMissing(['province', 'industries', 'careerInterests']);

        return [
            'id' => $p->id,
            'category' => $p->category,
            'headline' => $p->headline,
            'bio' => $p->bio,
            'province' => $p->province ? ['id' => $p->province->id, 'name' => $p->province->name, 'active' => $p->province->isActive()] : null,
            'town' => $p->town,
            'availability' => $p->availability,
            'availability_note' => $p->availability_note,
            'open_to' => array_values($p->open_to ?? []),
            'industries' => $p->industries->sortBy('sort_order')->values()->map(fn ($i) => [
                'id' => $i->id, 'name' => $i->name, 'active' => $i->isActive(),
            ]),
            'career_interests' => $p->careerInterests->pluck('title'),
            'visibility' => $p->visibility,
            'updated_at' => $p->updated_at?->toIso8601ZuluString(),
        ];
    }
}
