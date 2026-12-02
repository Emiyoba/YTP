<?php

namespace App\Modules\Cvs\Models;

use App\Modules\Documents\Models\Document;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * An immutable saved CV version (D-033, D-041): the database refuses every update.
 *
 * @property string $id
 * @property string $cv_id
 * @property string $user_id
 * @property int $version_number
 * @property array<string, mixed> $content
 * @property string $content_sha256
 * @property ?string $document_id
 * @property string $source
 * @property Carbon $created_at
 */
class CvVersion extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    /** Written by CvService only. */
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['content' => 'array', 'version_number' => 'integer'];
    }

    /** @return BelongsTo<Cv, $this> */
    public function cv(): BelongsTo
    {
        return $this->belongsTo(Cv::class);
    }

    /** @return BelongsTo<Document, $this> */
    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }
}
