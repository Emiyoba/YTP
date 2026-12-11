<?php

namespace App\Modules\Mentorship\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * An affiliated mentor invited to a programme (M7.7a, P6, D-179): invited → active or declined; active → left
 * (P9 then ends their programme mentorships and the participants wait for a new mentor).
 *
 * @property string $id
 * @property string $programme_id
 * @property string $user_id
 * @property string $status
 * @property ?string $invited_by
 * @property Carbon $invited_at
 * @property ?Carbon $responded_at
 * @property ?Carbon $ended_at
 * @property ?string $end_reason
 */
class MentorshipProgrammeMentor extends Model
{
    use HasUuids;

    public const INVITED = 'invited';

    public const ACTIVE = 'active';

    public const DECLINED = 'declined';

    public const LEFT = 'left';

    protected $fillable = ['programme_id', 'user_id', 'status', 'invited_by', 'invited_at'];

    protected function casts(): array
    {
        return ['invited_at' => 'datetime', 'responded_at' => 'datetime', 'ended_at' => 'datetime'];
    }

    /** @return BelongsTo<MentorshipProgramme, $this> */
    public function programme(): BelongsTo
    {
        return $this->belongsTo(MentorshipProgramme::class, 'programme_id');
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
