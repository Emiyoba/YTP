<?php

namespace App\Modules\Learning\Models;

use App\Modules\Documents\Models\Document;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One item of a lesson (M8.3, R5 to R7): text, file, video link or external link. A per-kind CHECK fixes which
 * columns each kind fills.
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
 * @property-read LearningLesson $lesson
 * @property-read ?Document $document
 * @property-read ?LearningVideoHost $videoHost
 */
class LearningItem extends Model
{
    use HasUuids;

    public const KINDS = ['text', 'file', 'video', 'link'];

    protected $fillable = ['lesson_id', 'position', 'kind', 'title', 'required', 'body', 'document_id', 'file_mode', 'url', 'source_url', 'video_host_id', 'summary', 'copied_from_id'];

    protected function casts(): array
    {
        return ['required' => 'boolean'];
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
