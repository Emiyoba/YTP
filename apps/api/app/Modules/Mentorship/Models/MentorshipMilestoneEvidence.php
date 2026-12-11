<?php

namespace App\Modules\Mentorship\Models;

use App\Modules\Documents\Models\Document;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A file or link attached to a milestone by the mentor or the mentee (M7.6a, N10). At most 3 open per
 * milestone; none removed once the milestone is achieved (database trigger).
 *
 * @property string $id
 * @property string $milestone_id
 * @property ?string $document_id
 * @property ?string $url
 * @property string $label
 * @property string $added_by
 * @property ?Carbon $removed_at
 */
class MentorshipMilestoneEvidence extends Model
{
    use HasUuids;

    public const MAX_OPEN = 3;

    protected $table = 'mentorship_milestone_evidence';

    protected $fillable = ['milestone_id', 'document_id', 'url', 'label', 'added_by', 'removed_at'];

    protected function casts(): array
    {
        return ['removed_at' => 'datetime'];
    }

    /** @return BelongsTo<Document, $this> */
    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }
}
