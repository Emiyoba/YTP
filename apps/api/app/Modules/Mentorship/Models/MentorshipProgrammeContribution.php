<?php

namespace App\Modules\Mentorship\Models;

use App\Modules\Opportunities\Models\Organisation;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A link a supporting organisation offers to a programme (M7.7b, P13, D-179). Links only, never files. A
 * content manager of the programme's organisation accepts it (it becomes an organisation material with the
 * supporter named) or declines it with a message.
 *
 * @property string $id
 * @property string $programme_id
 * @property string $organisation_id
 * @property ?string $submitted_by
 * @property string $title
 * @property ?string $description
 * @property string $url
 * @property string $usage
 * @property ?string $licence
 * @property string $status
 * @property ?string $reviewed_by
 * @property ?Carbon $reviewed_at
 * @property ?string $review_message
 * @property ?string $material_id
 * @property Carbon $created_at
 */
class MentorshipProgrammeContribution extends Model
{
    use HasUuids;

    public const SUBMITTED = 'submitted';

    public const ACCEPTED = 'accepted';

    public const DECLINED = 'declined';

    /** Waiting contributions a supporter may have for one programme. */
    public const MAX_WAITING = 10;

    protected $fillable = ['programme_id', 'organisation_id', 'submitted_by', 'title', 'description', 'url', 'usage', 'licence', 'status'];

    protected function casts(): array
    {
        return ['reviewed_at' => 'datetime'];
    }

    /** @return BelongsTo<MentorshipProgramme, $this> */
    public function programme(): BelongsTo
    {
        return $this->belongsTo(MentorshipProgramme::class, 'programme_id');
    }

    /** @return BelongsTo<Organisation, $this> */
    public function organisation(): BelongsTo
    {
        return $this->belongsTo(Organisation::class);
    }
}
