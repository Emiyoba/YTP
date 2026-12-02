<?php

namespace App\Modules\Talent\Models;

use App\Modules\Documents\Models\TalentEvidence;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A project, portfolio item or achievement (D-084). Owner-only; no
 * verification columns.
 *
 * @property string $id
 * @property string $user_id
 * @property string $type
 * @property string $title
 * @property ?string $role
 * @property ?string $description
 * @property ?Carbon $start_date
 * @property ?Carbon $end_date
 * @property ?string $url
 * @property int $position
 */
class TalentProject extends Model
{
    use HasUuids;

    protected $table = 'talent_projects';

    public const TYPES = ['academic', 'practical', 'research', 'achievement', 'other'];

    public const MAX_PER_USER = 30;

    protected $fillable = ['type', 'title', 'role', 'description', 'start_date', 'end_date', 'url'];

    protected function casts(): array
    {
        return ['start_date' => 'date', 'end_date' => 'date', 'position' => 'integer'];
    }

    /** @return HasMany<TalentEvidence, $this> supporting documents attached to this record (6.3) */
    public function evidence(): HasMany
    {
        return $this->hasMany(TalentEvidence::class, 'record_id')->where('record_type', 'project')->orderBy('created_at');
    }
}
