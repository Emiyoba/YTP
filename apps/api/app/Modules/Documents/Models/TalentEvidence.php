<?php

namespace App\Modules\Documents\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One of a user's clean documents attached as evidence to one of their
 * education, certification, experience or project records (M2 Stage 6.3,
 * D-088). Links never change; the database removes them with the record.
 *
 * @property string $id
 * @property string $user_id
 * @property string $document_id
 * @property string $record_type
 * @property string $record_id
 * @property Carbon $created_at
 */
class TalentEvidence extends Model
{
    use HasUuids;

    /** At most five documents per record (also enforced by the database). */
    public const MAX_PER_RECORD = 5;

    public const UPDATED_AT = null;

    protected $table = 'talent_evidence';

    /** Written only by EvidenceLinks, never mass-assigned from input. */
    protected $guarded = ['*'];

    /** @return BelongsTo<Document, $this> */
    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }
}
