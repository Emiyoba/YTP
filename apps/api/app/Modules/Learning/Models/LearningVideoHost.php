<?php

namespace App\Modules\Learning\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * An allowed video host (M8.3, C5, Z4): staff-maintained; switched off, never deleted. `key` marks the seeded
 * hosts whose addresses are normalised (YouTube to its privacy-enhanced address).
 *
 * @property string $id
 * @property ?string $key
 * @property string $name
 * @property list<string> $domains
 * @property bool $active
 */
class LearningVideoHost extends Model
{
    use HasUuids;

    protected $fillable = ['key', 'name', 'domains', 'active'];

    protected function casts(): array
    {
        return ['domains' => 'array', 'active' => 'boolean'];
    }
}
