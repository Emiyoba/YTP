<?php

namespace App\Modules\Mentorship\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * An organisation module or material attached to a programme (M7.7b, P10, D-179). Each programme mentorship
 * receives it as an assignment or share marked with this row; removing it withdraws them all.
 *
 * @property string $id
 * @property string $programme_id
 * @property ?string $module_id
 * @property ?string $material_id
 * @property ?string $added_by
 * @property Carbon $added_at
 * @property ?Carbon $removed_at
 * @property ?string $removed_by
 */
class MentorshipProgrammeResource extends Model
{
    use HasUuids;

    public const MAX_PER_PROGRAMME = 30;

    protected $fillable = ['programme_id', 'module_id', 'material_id', 'added_by', 'added_at'];

    protected function casts(): array
    {
        return ['added_at' => 'datetime', 'removed_at' => 'datetime'];
    }

    /** @return BelongsTo<MentorshipModule, $this> */
    public function module(): BelongsTo
    {
        return $this->belongsTo(MentorshipModule::class, 'module_id');
    }

    /** @return BelongsTo<MentorshipMaterial, $this> */
    public function material(): BelongsTo
    {
        return $this->belongsTo(MentorshipMaterial::class, 'material_id');
    }

    public function isOpen(): bool
    {
        return $this->removed_at === null;
    }
}
