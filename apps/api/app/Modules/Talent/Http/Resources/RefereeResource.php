<?php

namespace App\Modules\Talent\Http\Resources;

use App\Modules\Talent\Models\TalentReferee;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** The owner's referee (D-096). @mixin TalentReferee */
class RefereeResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var TalentReferee $r */
        $r = $this->resource;

        return [
            'id' => $r->id,
            'full_name' => $r->full_name,
            'job_title' => $r->job_title,
            'organisation' => $r->organisation,
            'relationship' => $r->relationship,
            'phone' => $r->phone,
            'email' => $r->email,
            'permission_confirmed_at' => $r->permission_confirmed_at?->toIso8601ZuluString(),
            'position' => $r->position,
        ];
    }
}
