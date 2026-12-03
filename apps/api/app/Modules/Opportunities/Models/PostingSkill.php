<?php

namespace App\Modules\Opportunities\Models;

use App\Modules\Talent\Models\Skill;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A skill a posting asks for (M3.3): a catalogue skill or the employer's own wording.
 *
 * @property string $id
 * @property string $posting_id
 * @property ?string $skill_id
 * @property ?string $custom_name
 * @property ?string $custom_key
 * @property int $position
 */
class PostingSkill extends Model
{
    use HasUuids;

    protected $guarded = [];

    /** @return BelongsTo<Skill, $this> */
    public function skill(): BelongsTo
    {
        return $this->belongsTo(Skill::class);
    }
}
