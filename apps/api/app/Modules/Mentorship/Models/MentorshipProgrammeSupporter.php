<?php

namespace App\Modules\Mentorship\Models;

use App\Modules\Opportunities\Models\Organisation;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A supporting organisation of a programme (M7.7b, P13, D-179): invited by a manager, accepted by the
 * supporter's mentorship administrator with a statement and sponsored places; either side ends it. The
 * supporter never sees participants.
 *
 * @property string $id
 * @property string $programme_id
 * @property string $organisation_id
 * @property string $status
 * @property ?string $statement
 * @property ?int $sponsored_places
 * @property ?string $invited_by
 * @property Carbon $invited_at
 * @property ?string $responded_by
 * @property ?Carbon $responded_at
 * @property ?string $ended_by
 * @property ?Carbon $ended_at
 * @property ?string $ended_side
 */
class MentorshipProgrammeSupporter extends Model
{
    use HasUuids;

    public const INVITED = 'invited';

    public const ACTIVE = 'active';

    public const DECLINED = 'declined';

    public const ENDED = 'ended';

    public const OPEN = [self::INVITED, self::ACTIVE];

    public const MAX_PER_PROGRAMME = 10;

    protected $fillable = ['programme_id', 'organisation_id', 'status', 'invited_by', 'invited_at'];

    protected function casts(): array
    {
        return ['invited_at' => 'datetime', 'responded_at' => 'datetime', 'ended_at' => 'datetime', 'sponsored_places' => 'integer'];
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
