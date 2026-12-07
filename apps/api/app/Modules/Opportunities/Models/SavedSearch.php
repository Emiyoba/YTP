<?php

namespace App\Modules\Opportunities\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A young person's saved search (M3.9.1, D-128): the public search's filters with a name. Job alerts
 * are off until turned on (J2); at most 10 per person and 5 with alerts (J4, also a database guard).
 *
 * @property string $id
 * @property string $user_id
 * @property string $name
 * @property array<string, mixed> $filters
 * @property bool $alerts_enabled
 * @property ?Carbon $alerts_since
 * @property ?Carbon $last_alerted_at
 * @property Carbon $created_at
 */
class SavedSearch extends Model
{
    use HasUuids;

    public const MAX_PER_PERSON = 10;

    public const MAX_WITH_ALERTS = 5;

    /** The public search's filters that a saved search keeps (no sort, page or closing soon). */
    public const FILTER_KEYS = ['q', 'type', 'province', 'remote', 'arrangement', 'experience', 'industry', 'paid'];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['filters' => 'array', 'alerts_enabled' => 'boolean', 'alerts_since' => 'datetime', 'last_alerted_at' => 'datetime'];
    }
}
