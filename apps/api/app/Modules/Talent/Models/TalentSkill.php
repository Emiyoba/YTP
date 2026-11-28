<?php

namespace App\Modules\Talent\Models;

use App\Modules\Talent\Moderation\Services\ModerationLifecycle;
use App\Modules\Talent\Support\TermKey;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A skill on a youth profile (D-057, D-064): a catalogue skill or the user's
 * own wording, usable immediately. Self-declared; never verified in M2.
 *
 * @property string $id
 * @property string $user_id
 * @property ?string $skill_id
 * @property ?string $custom_name
 * @property ?string $custom_key
 * @property string $proficiency
 * @property ?string $experience
 * @property bool $is_top
 */
class TalentSkill extends Model
{
    use HasUuids;

    public const MAX_PER_USER = 50;

    public const MAX_TOP = 5;

    public const PROFICIENCIES = ['beginner', 'intermediate', 'advanced', 'expert'];

    public const EXPERIENCE = ['lt_1', '1_2', '3_5', 'gt_5'];

    protected $fillable = ['skill_id', 'custom_name', 'proficiency', 'experience', 'is_top'];

    protected function casts(): array
    {
        return ['is_top' => 'boolean', 'position' => 'integer'];
    }

    protected static function booted(): void
    {
        static::saving(function (TalentSkill $s) {
            $s->custom_key = $s->custom_name === null ? null : TermKey::of($s->custom_name);
        });
        // Checkpoint 4.3: an edited or linked wording supersedes a pending appeal and ends any
        // exception; deletion withdraws the appeal and ends the exception (M2_PLAN §1c rule 6).
        static::updated(function (TalentSkill $s) {
            if ($s->wasChanged(['custom_name', 'skill_id'])) {
                app(ModerationLifecycle::class)->wordingChanged('skill', $s->id);
            }
        });
        static::deleted(fn (TalentSkill $s) => app(ModerationLifecycle::class)->entryDeleted('skill', $s->id));
    }

    /** @return BelongsTo<Skill, $this> */
    public function skill(): BelongsTo
    {
        return $this->belongsTo(Skill::class);
    }
}
