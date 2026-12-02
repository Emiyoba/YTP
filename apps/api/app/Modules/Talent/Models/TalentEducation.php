<?php

namespace App\Modules\Talent\Models;

use App\Modules\Documents\Models\TalentEvidence;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * An education record (D-048). Always self-declared in M2 (D-051): the
 * verification columns are not fillable and a database CHECK pins them.
 *
 * @property string $id
 * @property string $user_id
 * @property string $level
 * @property string $institution_name
 * @property string $qualification
 * @property ?string $field_of_study
 * @property ?string $country_id
 * @property ?string $location
 * @property Carbon $start_date
 * @property ?Carbon $end_date
 * @property string $status
 * @property ?string $grade
 * @property ?string $description
 * @property int $position
 * @property string $verification_status
 */
class TalentEducation extends Model
{
    use HasUuids;

    protected $table = 'talent_education';

    public const LEVELS = [
        'secondary', 'certificate', 'diploma', 'advanced_diploma', 'bachelors', 'honours',
        'postgraduate_diploma', 'masters', 'doctorate', 'other',
    ];

    public const STATUSES = ['in_progress', 'completed', 'awaiting_results', 'discontinued'];

    public const MAX_PER_USER = 20;

    protected $fillable = [
        'level', 'institution_name', 'qualification', 'field_of_study', 'country_id', 'location',
        'start_date', 'end_date', 'status', 'grade', 'description',
    ];

    protected function casts(): array
    {
        return ['start_date' => 'date', 'end_date' => 'date', 'position' => 'integer'];
    }

    /** @return BelongsTo<Country, $this> */
    public function country(): BelongsTo
    {
        return $this->belongsTo(Country::class);
    }

    /** @return HasMany<TalentEvidence, $this> supporting documents attached to this record (6.3) */
    public function evidence(): HasMany
    {
        return $this->hasMany(TalentEvidence::class, 'record_id')->where('record_type', 'education')->orderBy('created_at');
    }
}
