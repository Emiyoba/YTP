<?php

namespace App\Modules\Mentorship\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * An action item in a mentorship (M7.5b §4.5), owned by the mentor or the mentee. History goes to
 * `mentorship_events`.
 *
 * @property string $id
 * @property string $mentorship_id
 * @property ?string $session_id
 * @property string $owner
 * @property string $title
 * @property ?Carbon $due_on
 * @property ?Carbon $done_at
 * @property ?string $done_by
 * @property ?string $created_by
 */
class MentorshipActionItem extends Model
{
    use HasUuids;

    public const MAX_OPEN = 30;

    protected $fillable = ['mentorship_id', 'session_id', 'owner', 'title', 'due_on', 'done_at', 'done_by', 'created_by'];

    protected function casts(): array
    {
        return ['due_on' => 'date', 'done_at' => 'datetime'];
    }

    /** @return BelongsTo<Mentorship, $this> */
    public function mentorship(): BelongsTo
    {
        return $this->belongsTo(Mentorship::class);
    }
}
