<?php

namespace App\Modules\Mentorship\Models;

use App\Modules\Opportunities\Models\OrganisationMember;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A member who manages one programme (M7.7a, P2, D-179). Managing also needs the member's
 * `mentorship.programme_manager` key; the row goes with the membership.
 *
 * @property string $id
 * @property string $programme_id
 * @property string $organisation_member_id
 * @property ?string $added_by
 * @property Carbon $added_at
 */
class MentorshipProgrammeManager extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $fillable = ['programme_id', 'organisation_member_id', 'added_by', 'added_at'];

    protected function casts(): array
    {
        return ['added_at' => 'datetime'];
    }

    /** @return BelongsTo<OrganisationMember, $this> */
    public function member(): BelongsTo
    {
        return $this->belongsTo(OrganisationMember::class, 'organisation_member_id');
    }
}
