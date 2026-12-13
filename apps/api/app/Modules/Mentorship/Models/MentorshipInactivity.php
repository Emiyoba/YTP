<?php

namespace App\Modules\Mentorship\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * The last activity of an active mentorship, its nudge and its flag (M7.9b, T13, D-202). New activity clears both.
 *
 * @property string $id
 * @property string $mentorship_id
 * @property Carbon $last_activity_at
 * @property ?Carbon $nudged_at
 * @property ?Carbon $flagged_at
 * @property ?string $flagged_to
 * @property ?Carbon $cleared_at
 */
class MentorshipInactivity extends Model
{
    use HasUuids;

    public const CREATED_AT = null;

    protected $table = 'mentorship_inactivity';

    protected $fillable = ['mentorship_id', 'last_activity_at'];

    protected function casts(): array
    {
        return ['last_activity_at' => 'datetime', 'nudged_at' => 'datetime', 'flagged_at' => 'datetime', 'cleared_at' => 'datetime'];
    }

    /** @return BelongsTo<Mentorship, $this> */
    public function mentorship(): BelongsTo
    {
        return $this->belongsTo(Mentorship::class);
    }
}
