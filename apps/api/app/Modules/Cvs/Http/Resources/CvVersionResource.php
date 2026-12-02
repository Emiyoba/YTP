<?php

namespace App\Modules\Cvs\Http\Resources;

use App\Modules\Cvs\Models\CvVersion;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A saved CV version, to its owner. The snapshot content is included only when asked for
 * (viewing one version); never storage keys or hashes of uploaded files.
 *
 * @mixin CvVersion
 */
class CvVersionResource extends JsonResource
{
    public bool $withContent = false;

    public ?string $primaryVersionId = null;

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var CvVersion $v */
        $v = $this->resource;

        return [
            'id' => $v->id,
            'version_number' => $v->version_number,
            'source' => $v->source,
            'created_at' => $v->created_at?->toIso8601ZuluString(),
            'is_primary' => $this->primaryVersionId === $v->id,
            'content' => $this->when($this->withContent, fn () => $v->content),
        ];
    }
}
