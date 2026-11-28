<?php

namespace App\Modules\Talent\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Base for reference data (industries, provinces, languages). Entries are
 * identified by a stable slug and are retired, never deleted (D-045).
 *
 * @property string $id
 * @property string $slug
 * @property string $name
 * @property string $status
 * @property int $sort_order
 */
abstract class ReferenceItem extends Model
{
    use HasUuids;

    public const ACTIVE = 'active';

    protected $fillable = ['slug', 'name', 'status', 'sort_order'];

    /** @param  Builder<static>  $query */
    public function scopeActive(Builder $query): void
    {
        $query->where('status', self::ACTIVE)->orderBy('sort_order')->orderBy('name');
    }

    public function isActive(): bool
    {
        return $this->status === self::ACTIVE;
    }
}
