<?php

namespace App\Modules\Mentorship\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A module (M7.6b, M7_6_PLAN §4.3, N7, D-170): ordered items owned by a mentor or an organisation. Draft, then
 * published, then archived; a change to a published module raises its revision.
 *
 * @property string $id
 * @property ?string $owner_user_id
 * @property ?string $owner_organisation_id
 * @property ?string $created_by
 * @property string $title
 * @property ?string $description
 * @property ?string $objectives
 * @property ?int $estimated_minutes
 * @property string $status
 * @property int $revision
 * @property ?Carbon $published_at
 */
class MentorshipModule extends Model
{
    use HasUuids;

    public const DRAFT = 'draft';

    public const PUBLISHED = 'published';

    public const ARCHIVED = 'archived';

    public const MAX_ITEMS = 40;

    public const MAX_PER_OWNER = 100;

    protected $fillable = ['owner_user_id', 'owner_organisation_id', 'created_by', 'title', 'description', 'objectives', 'estimated_minutes', 'status', 'revision', 'published_at'];

    protected function casts(): array
    {
        return ['estimated_minutes' => 'integer', 'revision' => 'integer', 'published_at' => 'datetime'];
    }

    /** @return HasMany<MentorshipModuleItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(MentorshipModuleItem::class, 'module_id')->orderBy('position');
    }

    public function wasPublished(): bool
    {
        return $this->published_at !== null;
    }
}
