<?php

namespace App\Modules\Learning\Models;

use App\Modules\Documents\Models\Document;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One item of a lesson (M8.3, R5 to R7): text, file, video link, external link or (M8.7) quiz. A per-kind CHECK fixes
 * which columns each kind fills; a quiz has a pass mark, an attempt limit (null: unlimited) and may be the final quiz.
 *
 * @property string $id
 * @property string $lesson_id
 * @property int $position
 * @property string $kind
 * @property string $title
 * @property bool $required
 * @property ?string $body
 * @property ?string $document_id
 * @property ?string $file_mode
 * @property ?string $url
 * @property ?string $source_url
 * @property ?string $video_host_id
 * @property ?string $summary
 * @property ?int $pass_mark
 * @property ?int $max_attempts
 * @property bool $is_final
 * @property-read LearningLesson $lesson
 * @property-read ?Document $document
 * @property-read ?LearningVideoHost $videoHost
 * @property-read Collection<int, LearningQuizQuestion> $questions
 */
class LearningItem extends Model
{
    use HasUuids;

    public const QUIZ = 'quiz';

    public const KINDS = ['text', 'file', 'video', 'link', self::QUIZ];

    public const DEFAULT_PASS_MARK = 70;

    public const DEFAULT_MAX_ATTEMPTS = 3;

    protected $fillable = ['lesson_id', 'position', 'kind', 'title', 'required', 'body', 'document_id', 'file_mode', 'url', 'source_url', 'video_host_id', 'summary', 'pass_mark', 'max_attempts', 'is_final', 'copied_from_id'];

    protected function casts(): array
    {
        return ['required' => 'boolean', 'is_final' => 'boolean', 'pass_mark' => 'integer', 'max_attempts' => 'integer'];
    }

    /** @return HasMany<LearningQuizQuestion, $this> */
    public function questions(): HasMany
    {
        return $this->hasMany(LearningQuizQuestion::class, 'item_id')->orderBy('position');
    }

    /** @return BelongsTo<LearningLesson, $this> */
    public function lesson(): BelongsTo
    {
        return $this->belongsTo(LearningLesson::class, 'lesson_id');
    }

    /** @return BelongsTo<Document, $this> */
    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class, 'document_id');
    }

    /** @return BelongsTo<LearningVideoHost, $this> */
    public function videoHost(): BelongsTo
    {
        return $this->belongsTo(LearningVideoHost::class, 'video_host_id');
    }
}
