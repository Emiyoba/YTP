<?php

namespace App\Modules\Mentorship\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * An application to a programme (M7.7a, P3 to P5, D-179): submitted → accepted (the applicant confirms within 7
 * days) → confirmed; or declined, withdrawn, lapsed (not confirmed in time) or cancelled (the programme ended).
 *
 * @property string $id
 * @property string $programme_id
 * @property string $applicant_id
 * @property string $statement
 * @property bool $eligibility_confirmed
 * @property bool $share_talent_profile
 * @property string $status
 * @property ?string $decided_by
 * @property ?Carbon $decided_at
 * @property ?string $decision_message
 * @property ?Carbon $confirm_by
 * @property ?Carbon $confirmed_at
 * @property ?Carbon $closed_at
 * @property Carbon $created_at
 */
class MentorshipProgrammeApplication extends Model
{
    use HasUuids;

    public const SUBMITTED = 'submitted';

    public const ACCEPTED = 'accepted';

    public const DECLINED = 'declined';

    public const WITHDRAWN = 'withdrawn';

    public const CONFIRMED = 'confirmed';

    public const LAPSED = 'lapsed';

    public const CANCELLED = 'cancelled';

    /** Waiting for someone: counts against the person's limit (P7). */
    public const WAITING = [self::SUBMITTED, self::ACCEPTED];

    public const MAX_WAITING_PER_PERSON = 3;

    public const CONFIRM_DAYS = 7;

    protected $fillable = ['programme_id', 'applicant_id', 'statement', 'eligibility_confirmed', 'share_talent_profile', 'status', 'confirm_by'];

    protected function casts(): array
    {
        return [
            'eligibility_confirmed' => 'boolean', 'share_talent_profile' => 'boolean',
            'decided_at' => 'datetime', 'confirm_by' => 'datetime', 'confirmed_at' => 'datetime', 'closed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<MentorshipProgramme, $this> */
    public function programme(): BelongsTo
    {
        return $this->belongsTo(MentorshipProgramme::class, 'programme_id');
    }

    /** @return BelongsTo<User, $this> */
    public function applicant(): BelongsTo
    {
        return $this->belongsTo(User::class, 'applicant_id');
    }
}
