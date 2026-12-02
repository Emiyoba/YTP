<?php

namespace App\Modules\Cvs\Http\Resources;

use App\Modules\Cvs\Models\Cv;
use App\Modules\Cvs\Models\PrimaryCv;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** A CV series, to its owner: its draft (built CVs) and its saved versions, newest first. @mixin Cv */
class CvResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var Cv $cv */
        $cv = $this->resource;
        $primary = PrimaryCv::whereKey($cv->user_id)->value('cv_version_id');

        return [
            'id' => $cv->id,
            'title' => $cv->title,
            'kind' => $cv->kind,
            'template' => $cv->template,
            'draft' => $cv->draft,
            'versions' => $cv->versions->map(function ($version) use ($primary) {
                $resource = new CvVersionResource($version);
                $resource->primaryVersionId = $primary;

                return $resource;
            })->values(),
            'created_at' => $cv->created_at?->toIso8601ZuluString(),
            'updated_at' => $cv->updated_at?->toIso8601ZuluString(),
        ];
    }
}
