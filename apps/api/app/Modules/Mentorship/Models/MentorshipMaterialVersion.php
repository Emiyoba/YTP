<?php

namespace App\Modules\Mentorship\Models;

use App\Modules\Documents\Models\Document;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One version of a library item (M7.6a): a `mentorship` document or an `https` link. Append-only (the M7.5
 * history guard); a share always serves the material's current version.
 *
 * @property int $id
 * @property string $material_id
 * @property int $version
 * @property ?string $document_id
 * @property ?string $url
 * @property ?string $note
 * @property ?string $actor_id
 */
class MentorshipMaterialVersion extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['material_id', 'version', 'document_id', 'url', 'note', 'actor_id'];

    protected function casts(): array
    {
        return ['version' => 'integer'];
    }

    /** @return BelongsTo<Document, $this> */
    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }
}
