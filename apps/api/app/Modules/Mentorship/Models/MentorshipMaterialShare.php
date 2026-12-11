<?php

namespace App\Modules\Mentorship\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A library item shared into one mentorship (M7.6a). It ends when withdrawn or when the mentorship ends (N6).
 *
 * @property string $id
 * @property string $material_id
 * @property string $mentorship_id
 * @property ?string $shared_by
 * @property Carbon $shared_at
 * @property ?Carbon $withdrawn_at
 * @property ?string $withdrawn_by
 * @property ?string $withdraw_kind
 * @property ?string $programme_resource_id
 */
class MentorshipMaterialShare extends Model
{
    use HasUuids;

    protected $fillable = ['material_id', 'mentorship_id', 'shared_by', 'shared_at', 'withdrawn_at', 'withdrawn_by', 'withdraw_kind', 'programme_resource_id'];

    protected function casts(): array
    {
        return ['shared_at' => 'datetime', 'withdrawn_at' => 'datetime'];
    }

    /** @return BelongsTo<MentorshipMaterial, $this> */
    public function material(): BelongsTo
    {
        return $this->belongsTo(MentorshipMaterial::class, 'material_id');
    }

    public function isOpen(): bool
    {
        return $this->withdrawn_at === null;
    }
}
