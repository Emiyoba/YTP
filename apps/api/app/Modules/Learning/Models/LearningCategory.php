<?php

namespace App\Modules\Learning\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A course category (M8.2, Z7): a seeded list YTP staff maintain. Made inactive, never deleted, so courses
 * that use it keep it.
 *
 * @property string $id
 * @property string $slug
 * @property string $name
 * @property int $sort_order
 * @property bool $active
 */
class LearningCategory extends Model
{
    use HasUuids;

    protected $fillable = ['slug', 'name', 'sort_order', 'active'];

    protected function casts(): array
    {
        return ['active' => 'boolean', 'sort_order' => 'integer'];
    }

    /** @param  Builder<static>  $query */
    public function scopeOrdered(Builder $query): void
    {
        $query->orderBy('sort_order')->orderBy('name');
    }
}
