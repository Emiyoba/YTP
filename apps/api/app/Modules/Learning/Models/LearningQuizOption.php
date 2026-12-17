<?php

namespace App\Modules\Learning\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One option of a quiz question (M8.7). `is_correct` is the answer key: it never reaches a learner (R11).
 *
 * @property string $id
 * @property string $question_id
 * @property int $position
 * @property string $text
 * @property bool $is_correct
 * @property ?string $copied_from_id
 */
class LearningQuizOption extends Model
{
    use HasUuids;

    protected $fillable = ['question_id', 'position', 'text', 'is_correct', 'copied_from_id'];

    protected $hidden = ['is_correct'];

    protected function casts(): array
    {
        return ['is_correct' => 'boolean'];
    }

    /** @return BelongsTo<LearningQuizQuestion, $this> */
    public function question(): BelongsTo
    {
        return $this->belongsTo(LearningQuizQuestion::class, 'question_id');
    }
}
