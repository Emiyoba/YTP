<?php

namespace App\Modules\Talent\Http\Resources;

use App\Modules\Talent\Models\Skill;
use App\Modules\Talent\Models\TalentSkill;
use App\Modules\Talent\Moderation\Services\TalentContentVisibility;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The owner's skill entry. Catalogue and custom entries are presented the
 * same way, both self-declared (D-064, D-066). `catalogue_match` (custom
 * entries) and `skill.replaced_by` (retired skills) let the user choose to
 * link; nothing is changed automatically.
 *
 * @mixin TalentSkill
 */
class TalentSkillResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var TalentSkill $s */
        $s = $this->resource;
        $s->loadMissing(['skill.category', 'skill.replacedBy']);
        $match = $s->skill_id === null ? Skill::activeMatching((string) $s->custom_key) : null;

        return [
            'id' => $s->id,
            'name' => $s->skill?->name ?? $s->custom_name,
            'source' => $s->skill_id !== null ? 'catalogue' : 'custom',
            'skill' => $s->skill ? [
                'id' => $s->skill->id,
                'name' => $s->skill->name,
                'category' => $s->skill->category ? ['id' => $s->skill->category->id, 'name' => $s->skill->category->name] : null,
                'type' => $s->skill->skill_type,
                'active' => $s->skill->isActive(),
                'replaced_by' => ! $s->skill->isActive() && $s->skill->replacedBy?->isActive()
                    ? ['id' => $s->skill->replacedBy->id, 'name' => $s->skill->replacedBy->name] : null,
            ] : null,
            'custom_name' => $s->custom_name,
            'catalogue_match' => $match ? ['id' => $match->id, 'name' => $match->name] : null,
            'proficiency' => $s->proficiency,
            'experience' => $s->experience,
            'is_top' => $s->is_top,
            'verification' => VerificationLabel::for('self_declared'),
            // Owner-only moderation status; never the restriction reason (D-077).
            'moderation' => app(TalentContentVisibility::class)->ownerStatus($s),
            'updated_at' => $s->updated_at?->toIso8601ZuluString(),
        ];
    }
}
