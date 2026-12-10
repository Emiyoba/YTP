<?php

namespace App\Modules\Mentorship\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A mentoring topic from the catalogue YTP staff maintain (M7.2). Made inactive, never deleted, so
 * profiles that chose it keep it.
 *
 * @property string $id
 * @property string $slug
 * @property string $name
 * @property string $description
 * @property string $status
 * @property int $sort_order
 */
class MentorTopic extends Model
{
    use HasUuids;

    public const ACTIVE = 'active';

    public const INACTIVE = 'inactive';

    protected $fillable = ['slug', 'name', 'description', 'status', 'sort_order'];

    /** @param  Builder<static>  $query */
    public function scopeActive(Builder $query): void
    {
        $query->where('status', self::ACTIVE)->orderBy('sort_order')->orderBy('name');
    }
}
