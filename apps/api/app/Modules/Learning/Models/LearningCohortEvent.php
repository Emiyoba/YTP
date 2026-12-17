<?php

namespace App\Modules\Learning\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One step in a cohort's history (M8.9). Append-only (database guard).
 *
 * @property string $id
 * @property string $cohort_id
 * @property ?string $actor_id
 * @property string $event
 * @property ?int $count
 * @property Carbon $created_at
 */
class LearningCohortEvent extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    protected $fillable = ['cohort_id', 'actor_id', 'event', 'count'];
}
