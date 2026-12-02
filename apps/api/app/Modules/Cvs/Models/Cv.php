<?php

namespace App\Modules\Cvs\Models;

use App\Modules\Documents\Models\Document;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A CV series (M2 Stage 7, D-041, D-094). A built CV has an editable draft that
 * refers to profile items by id; an uploaded CV holds uploaded files only. Saved
 * versions are immutable snapshots.
 *
 * @property string $id
 * @property string $user_id
 * @property string $title
 * @property string $kind
 * @property ?string $template
 * @property ?array<string, mixed> $draft
 * @property ?string $pending_document_id
 * @property int $next_version_number
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class Cv extends Model
{
    use HasUuids;

    public const BUILT = 'built';

    public const UPLOADED = 'uploaded';

    public const TEMPLATES = ['classic', 'modern'];

    /** D-090 item 2 (also enforced by the database). */
    public const MAX_PER_USER = 10;

    /** Saved versions kept per built CV series (abuse limit; older versions can be deleted). */
    public const MAX_VERSIONS = 50;

    /** Written by CvService only, never mass-assigned from input. */
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['draft' => 'array', 'next_version_number' => 'integer'];
    }

    /** @return BelongsTo<Document, $this> an uploaded file still being checked (or failed/removed), uploaded CVs only */
    public function pendingDocument(): BelongsTo
    {
        return $this->belongsTo(Document::class, 'pending_document_id');
    }

    /** @return HasMany<CvVersion, $this> */
    public function versions(): HasMany
    {
        return $this->hasMany(CvVersion::class)->orderByDesc('version_number');
    }
}
