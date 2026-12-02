<?php

namespace App\Modules\Documents\Http\Resources;

use App\Modules\Documents\Models\Document;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The owner's view of a document. Never includes the storage key, hash,
 * scanner version or threat name.
 *
 * @mixin Document
 */
class DocumentResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var Document $d */
        $d = $this->resource;

        return [
            'id' => $d->id,
            'name' => $d->original_name,
            'type' => $d->extension,
            'size_bytes' => $d->size_bytes,
            'status' => $d->scan_status,
            'uploaded_at' => $d->created_at->toIso8601ZuluString(),
            'checked_at' => $d->scanned_at?->toIso8601ZuluString(),
            // Where it is attached as evidence (6.3): record type and id only.
            'used_in' => $d->evidenceLinks->map(fn ($link) => ['record_type' => $link->record_type, 'record_id' => $link->record_id])->values(),
        ];
    }
}
