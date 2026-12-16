<?php

namespace App\Modules\Learning\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One step in an enrolment's history (M8.6 A14). Append-only (database trigger); it goes with its enrolment.
 *
 * @property string $id
 * @property string $enrolment_id
 * @property string $event
 * @property Carbon $created_at
 */
class LearningEnrolmentEvent extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    protected $fillable = ['enrolment_id', 'event'];
}
