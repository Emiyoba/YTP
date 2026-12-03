<?php

namespace App\Modules\Opportunities\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A change to a published posting's core terms (M3.3): field => [from, to]. Append-only.
 *
 * @property string $id
 * @property string $posting_id
 * @property ?string $actor_id
 * @property array<string, array{from: mixed, to: mixed}> $changes
 * @property Carbon $created_at
 */
class PostingRevision extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['changes' => 'array'];
    }
}
