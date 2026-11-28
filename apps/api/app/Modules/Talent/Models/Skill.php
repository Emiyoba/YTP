<?php

namespace App\Modules\Talent\Models;

use App\Modules\Talent\Support\TermKey;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A standard catalogue skill (D-055, D-056). The UUID identifies the skill
 * for future matching; the slug never changes (database trigger); the name
 * may be edited by catalogue managers. `name_key` is derived from the name.
 *
 * @property string $id
 * @property string $slug
 * @property string $name
 * @property string $name_key
 * @property string $skill_category_id
 * @property string $skill_type
 * @property string $status
 * @property ?string $replaced_by_skill_id
 */
class Skill extends Model
{
    use HasUuids;

    public const ACTIVE = 'active';

    protected $fillable = ['slug', 'name', 'skill_category_id', 'skill_type', 'description', 'status', 'source', 'replaced_by_skill_id'];

    protected static function booted(): void
    {
        static::saving(function (Skill $skill) {
            $skill->name_key = TermKey::of($skill->name);
        });
    }

    /** @return BelongsTo<SkillCategory, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(SkillCategory::class, 'skill_category_id');
    }

    /** @return BelongsTo<Skill, $this> */
    public function replacedBy(): BelongsTo
    {
        return $this->belongsTo(Skill::class, 'replaced_by_skill_id');
    }

    /** @return HasMany<SkillAlias, $this> */
    public function aliases(): HasMany
    {
        return $this->hasMany(SkillAlias::class);
    }

    public function isActive(): bool
    {
        return $this->status === self::ACTIVE;
    }

    /** The active skill whose name or alias normalises to $key, if any. */
    public static function activeMatching(string $key): ?self
    {
        return self::where('status', self::ACTIVE)
            ->where(fn ($q) => $q->where('name_key', $key)->orWhereHas('aliases', fn ($a) => $a->where('alias_key', $key)))
            ->first();
    }
}
