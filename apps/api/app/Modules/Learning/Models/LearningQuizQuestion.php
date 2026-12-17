<?php

namespace App\Modules\Learning\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One question of a quiz item (M8.7 K1): one answer, several answers, or true or false. Frozen with its version.
 *
 * @property string $id
 * @property string $item_id
 * @property int $position
 * @property string $kind
 * @property string $text
 * @property ?string $explanation
 * @property ?string $copied_from_id
 * @property-read Collection<int, LearningQuizOption> $options
 */
class LearningQuizQuestion extends Model
{
    use HasUuids;

    public const ONE = 'one';

    public const SEVERAL = 'several';

    public const TRUE_FALSE = 'true_false';

    public const KINDS = [self::ONE, self::SEVERAL, self::TRUE_FALSE];

    protected $fillable = ['item_id', 'position', 'kind', 'text', 'explanation', 'copied_from_id'];

    /** @return BelongsTo<LearningItem, $this> */
    public function item(): BelongsTo
    {
        return $this->belongsTo(LearningItem::class, 'item_id');
    }

    /** @return HasMany<LearningQuizOption, $this> */
    public function options(): HasMany
    {
        return $this->hasMany(LearningQuizOption::class, 'question_id')->orderBy('position');
    }
}
