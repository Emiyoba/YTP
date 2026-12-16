<?php

namespace App\Modules\Learning\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property string $id
 * @property string $version_id
 * @property int $position
 * @property string $title
 * @property ?string $summary
 */
class LearningModule extends Model
{
    use HasUuids;

    protected $fillable = ['version_id', 'position', 'title', 'summary', 'copied_from_id'];

    /** @return HasMany<LearningLesson, $this> */
    public function lessons(): HasMany
    {
        return $this->hasMany(LearningLesson::class, 'module_id')->orderBy('position');
    }
}
