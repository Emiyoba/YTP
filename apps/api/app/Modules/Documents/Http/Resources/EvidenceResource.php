<?php

namespace App\Modules\Documents\Http\Resources;

use App\Modules\Documents\Models\TalentEvidence;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A supporting document as listed on its owner's record: the document's id,
 * name, type, size and status only. Never the storage key, hash or scanner data.
 *
 * @mixin TalentEvidence
 */
class EvidenceResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var TalentEvidence $link */
        $link = $this->resource;
        $document = $link->document;

        return [
            'document_id' => $link->document_id,
            'name' => $document?->original_name,
            'type' => $document?->extension,
            'size_bytes' => $document?->size_bytes,
            'status' => $document?->scan_status,
            'attached_at' => $link->created_at?->toIso8601ZuluString(),
        ];
    }
}
