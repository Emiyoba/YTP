<?php

namespace App\Modules\Learning\Models;

use App\Modules\Opportunities\Models\OrganisationMember;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An instructor assigned to an organisation's course (M8.3, C10). The instructor decides whether their name
 * shows on the course page.
 *
 * @property string $id
 * @property string $course_id
 * @property string $organisation_member_id
 * @property bool $show_name
 * @property ?string $assigned_by
 * @property-read OrganisationMember $member
 */
class LearningCourseInstructor extends Model
{
    use HasUuids;

    protected $fillable = ['course_id', 'organisation_member_id', 'show_name', 'assigned_by'];

    protected function casts(): array
    {
        return ['show_name' => 'boolean'];
    }

    /** @return BelongsTo<OrganisationMember, $this> */
    public function member(): BelongsTo
    {
        return $this->belongsTo(OrganisationMember::class, 'organisation_member_id');
    }
}
