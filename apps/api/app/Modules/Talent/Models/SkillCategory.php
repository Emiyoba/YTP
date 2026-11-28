<?php

namespace App\Modules\Talent\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A skills catalogue category (D-055, D-072). Catalogue data: seeded
 * insert-only, then maintained by catalogue managers (D-071). Never deleted.
 *
 * @property string $id
 * @property string $slug
 * @property string $name
 * @property string $description
 * @property string $status
 * @property int $sort_order
 */
class SkillCategory extends Model
{
    use HasUuids;

    protected $fillable = ['slug', 'name', 'description', 'status', 'sort_order'];
}
