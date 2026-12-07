<?php

namespace App\Modules\Finance\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Something reconciliation found (M4.5, D-121). Open while it is still found; cleared when a later
 * run no longer finds it; or resolved by staff with a note.
 *
 * @property string $id
 * @property string $check
 * @property string $subject_type
 * @property string $subject_id
 * @property ?string $subject_reference
 * @property array<string, mixed> $details
 * @property string $status
 * @property string $first_run_id
 * @property string $last_run_id
 * @property Carbon $first_seen_at
 * @property Carbon $last_seen_at
 * @property ?Carbon $closed_at
 * @property ?string $resolved_by
 * @property ?string $resolution_note
 */
class ReconciliationFinding extends Model
{
    use HasUuids;

    public const OPEN = 'open';

    public const CLEARED = 'cleared';

    public const RESOLVED = 'resolved';

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['details' => 'array', 'first_seen_at' => 'datetime', 'last_seen_at' => 'datetime', 'closed_at' => 'datetime'];
    }
}
