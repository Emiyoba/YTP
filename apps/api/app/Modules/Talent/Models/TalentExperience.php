<?php

namespace App\Modules\Talent\Models;

use App\Modules\Documents\Models\TalentEvidence;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * An experience record (D-084). Always self-declared in M2 (D-051): the
 * verification columns are not fillable and a database CHECK pins them.
 *
 * @property string $id
 * @property string $user_id
 * @property string $type
 * @property string $title
 * @property string $organisation
 * @property ?string $location
 * @property Carbon $start_date
 * @property ?Carbon $end_date
 * @property bool $is_current
 * @property ?string $description
 * @property int $position
 * @property string $verification_status
 */
class TalentExperience extends Model
{
    use HasUuids;

    protected $table = 'talent_experiences';

    public const TYPES = [
        'employment', 'internship', 'attachment', 'volunteering', 'freelancing',
        'entrepreneurship', 'leadership', 'community', 'informal',
    ];

    public const MAX_PER_USER = 30;

    protected $fillable = [
        'type', 'title', 'organisation', 'location', 'start_date', 'end_date', 'is_current', 'description',
    ];

    protected function casts(): array
    {
        return ['start_date' => 'date', 'end_date' => 'date', 'is_current' => 'boolean', 'position' => 'integer'];
    }

    /** @return HasMany<TalentEvidence, $this> supporting documents attached to this record (6.3) */
    public function evidence(): HasMany
    {
        return $this->hasMany(TalentEvidence::class, 'record_id')->where('record_type', 'experience')->orderBy('created_at');
    }
}
