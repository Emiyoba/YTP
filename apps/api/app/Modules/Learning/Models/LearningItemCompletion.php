<?php

namespace App\Modules\Learning\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A learner's own "Mark as done" on one item of their pinned version (M8.6 A4). One per enrolment and item; a trigger
 * refuses items of another version and marks on an enrolment that is not active.
 *
 * @property string $id
 * @property string $enrolment_id
 * @property string $item_id
 * @property ?string $attempt_id the passed attempt, for a quiz (M8.7 K6)
 * @property Carbon $completed_at
 */
class LearningItemCompletion extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $fillable = ['enrolment_id', 'item_id', 'attempt_id', 'completed_at'];

    protected function casts(): array
    {
        return ['completed_at' => 'datetime'];
    }

    /** @return BelongsTo<LearningItem, $this> */
    public function item(): BelongsTo
    {
        return $this->belongsTo(LearningItem::class, 'item_id');
    }
}
