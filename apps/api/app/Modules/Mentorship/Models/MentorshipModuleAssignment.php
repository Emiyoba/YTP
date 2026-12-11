<?php

namespace App\Modules\Mentorship\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A module assigned to one mentorship (M7.6b). One open assignment per module and mentorship; it ends when
 * withdrawn or when the mentorship ends (N6).
 *
 * @property string $id
 * @property string $module_id
 * @property string $mentorship_id
 * @property ?string $assigned_by
 * @property Carbon $assigned_at
 * @property ?Carbon $withdrawn_at
 * @property ?string $withdrawn_by
 * @property ?string $withdraw_kind
 * @property ?string $programme_resource_id
 */
class MentorshipModuleAssignment extends Model
{
    use HasUuids;

    protected $fillable = ['module_id', 'mentorship_id', 'assigned_by', 'assigned_at', 'withdrawn_at', 'withdrawn_by', 'withdraw_kind', 'programme_resource_id'];

    protected function casts(): array
    {
        return ['assigned_at' => 'datetime', 'withdrawn_at' => 'datetime'];
    }

    /** @return BelongsTo<MentorshipModule, $this> */
    public function module(): BelongsTo
    {
        return $this->belongsTo(MentorshipModule::class, 'module_id');
    }

    public function isOpen(): bool
    {
        return $this->withdrawn_at === null;
    }
}
