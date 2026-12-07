<?php

namespace App\Modules\Finance\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One reconciliation run (M4.5, D-121).
 *
 * @property string $id
 * @property string $trigger
 * @property ?string $actor_id
 * @property Carbon $started_at
 * @property ?Carbon $finished_at
 * @property int $open_findings
 * @property int $new_findings
 * @property int $cleared_findings
 */
class ReconciliationRun extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['started_at' => 'datetime', 'finished_at' => 'datetime', 'open_findings' => 'integer', 'new_findings' => 'integer', 'cleared_findings' => 'integer'];
    }
}
