<?php

namespace App\Modules\Learning\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A learner's attempt at a quiz (M8.7 K5, K8): the shuffled order is stored when it starts; the server marks it on
 * submission; a trigger keeps it unchanged afterwards (K15).
 *
 * @property string $id
 * @property string $enrolment_id
 * @property string $item_id
 * @property int $attempt_no
 * @property string $status
 * @property list<array{q: string, o: list<string>}> $question_order
 * @property Carbon $started_at
 * @property ?Carbon $submitted_at
 * @property ?int $score
 * @property ?bool $passed
 * @property-read LearningItem $item
 * @property-read LearningEnrolment $enrolment
 */
class LearningQuizAttempt extends Model
{
    use HasUuids;

    public const STARTED = 'started';

    public const SUBMITTED = 'submitted';

    public $timestamps = false;

    protected $fillable = ['enrolment_id', 'item_id', 'attempt_no', 'status', 'question_order', 'started_at', 'submitted_at', 'score', 'passed'];

    protected function casts(): array
    {
        return ['question_order' => 'array', 'started_at' => 'datetime', 'submitted_at' => 'datetime', 'score' => 'integer', 'passed' => 'boolean'];
    }

    /** @return BelongsTo<LearningItem, $this> */
    public function item(): BelongsTo
    {
        return $this->belongsTo(LearningItem::class, 'item_id');
    }

    /** @return BelongsTo<LearningEnrolment, $this> */
    public function enrolment(): BelongsTo
    {
        return $this->belongsTo(LearningEnrolment::class, 'enrolment_id');
    }

    /** @return HasMany<LearningQuizAnswer, $this> */
    public function answers(): HasMany
    {
        return $this->hasMany(LearningQuizAnswer::class, 'attempt_id');
    }
}
