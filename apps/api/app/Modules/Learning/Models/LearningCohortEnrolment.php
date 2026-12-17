<?php

namespace App\Modules\Learning\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * An enrolment a member has through a cohort: made by it, or an earlier one linked to it (M8.9, S6).
 *
 * @property string $id
 * @property string $member_id
 * @property string $enrolment_id
 * @property bool $made_by_cohort
 * @property Carbon $created_at
 */
class LearningCohortEnrolment extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    protected $fillable = ['member_id', 'enrolment_id', 'made_by_cohort'];

    protected function casts(): array
    {
        return ['made_by_cohort' => 'boolean'];
    }
}
