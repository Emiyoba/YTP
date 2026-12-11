<?php

namespace App\Modules\Mentorship\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One item of a module (M7.6b, N7): a topic, a resource (a library item of the module's owner), an activity, a
 * reflection question or a discussion point. Items of a published module are archived, never deleted.
 *
 * @property string $id
 * @property string $module_id
 * @property int $position
 * @property string $kind
 * @property string $title
 * @property ?string $body
 * @property ?string $material_id
 * @property bool $required
 * @property ?Carbon $archived_at
 */
class MentorshipModuleItem extends Model
{
    use HasUuids;

    public const KINDS = ['topic', 'resource', 'activity', 'reflection', 'discussion'];

    protected $fillable = ['module_id', 'position', 'kind', 'title', 'body', 'material_id', 'required', 'archived_at'];

    protected function casts(): array
    {
        return ['position' => 'integer', 'required' => 'boolean', 'archived_at' => 'datetime'];
    }

    /** @return BelongsTo<MentorshipMaterial, $this> */
    public function material(): BelongsTo
    {
        return $this->belongsTo(MentorshipMaterial::class, 'material_id');
    }
}
