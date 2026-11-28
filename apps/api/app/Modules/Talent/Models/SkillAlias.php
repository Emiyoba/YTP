<?php

namespace App\Modules\Talent\Models;

use App\Modules\Talent\Support\TermKey;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An alternative name for a skill ("MS Excel" → Microsoft Excel). The key is
 * unique across all names and aliases (D-056).
 *
 * @property string $id
 * @property string $skill_id
 * @property string $alias
 * @property string $alias_key
 */
class SkillAlias extends Model
{
    use HasUuids;

    protected $fillable = ['skill_id', 'alias'];

    protected static function booted(): void
    {
        static::saving(function (SkillAlias $alias) {
            $alias->alias_key = TermKey::of($alias->alias);
        });
    }

    /** @return BelongsTo<Skill, $this> */
    public function skill(): BelongsTo
    {
        return $this->belongsTo(Skill::class);
    }
}
