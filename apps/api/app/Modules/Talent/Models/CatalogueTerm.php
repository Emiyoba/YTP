<?php

namespace App\Modules\Talent\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A catalogue manager's decision on a custom term (D-064, D-071). No user
 * identifiers; never changes a profile entry.
 *
 * @property string $id
 * @property string $kind
 * @property string $term_key
 * @property string $sample
 * @property string $status
 * @property ?string $resulting_skill_id
 * @property ?string $resulting_language_id
 * @property ?string $reviewed_by
 * @property ?Carbon $reviewed_at
 * @property ?string $review_note
 */
class CatalogueTerm extends Model
{
    use HasUuids;

    public const KINDS = ['skill', 'language'];

    public const STATUSES = ['open', 'added', 'aliased', 'dismissed'];

    /** A term is listed for review only when at least this many people use it (a review trigger, never a display condition). */
    public const REVIEW_THRESHOLD = 3;

    protected $fillable = ['kind', 'term_key', 'sample', 'status', 'resulting_skill_id', 'resulting_language_id', 'review_note'];

    protected function casts(): array
    {
        return ['reviewed_at' => 'datetime'];
    }

    /** @return BelongsTo<Skill, $this> */
    public function resultingSkill(): BelongsTo
    {
        return $this->belongsTo(Skill::class, 'resulting_skill_id');
    }

    /** @return BelongsTo<Language, $this> */
    public function resultingLanguage(): BelongsTo
    {
        return $this->belongsTo(Language::class, 'resulting_language_id');
    }
}
