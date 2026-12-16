<?php

namespace App\Modules\Learning\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property string $id
 * @property string $module_id
 * @property int $position
 * @property string $title
 * @property ?string $summary
 * @property-read LearningModule $module
 */
class LearningLesson extends Model
{
    use HasUuids;

    protected $fillable = ['module_id', 'position', 'title', 'summary', 'copied_from_id'];

    /** @return BelongsTo<LearningModule, $this> */
    public function module(): BelongsTo
    {
        return $this->belongsTo(LearningModule::class, 'module_id');
    }

    /** @return HasMany<LearningItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(LearningItem::class, 'lesson_id')->orderBy('position');
    }
}
