<?php

namespace App\Modules\Mentorship\Models;

use App\Models\User;
use App\Modules\Opportunities\Models\Organisation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One opening of a talent profile a mentee chose to share with a request (M7.4, K4, D-156). Shown to the
 * mentee. Append-only.
 *
 * @property int $id
 * @property ?string $mentorship_request_id
 * @property ?string $programme_application_id
 * @property ?string $viewer_id
 * @property ?string $organisation_id
 * @property Carbon $viewed_at
 */
class MentorshipProfileView extends Model
{
    public $timestamps = false;

    protected $fillable = ['mentorship_request_id', 'programme_application_id', 'viewer_id', 'organisation_id', 'viewed_at'];

    protected function casts(): array
    {
        return ['viewed_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function viewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'viewer_id');
    }

    /** @return BelongsTo<Organisation, $this> */
    public function organisation(): BelongsTo
    {
        return $this->belongsTo(Organisation::class);
    }
}
