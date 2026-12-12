<?php

namespace App\Modules\Mentorship\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A mentorship email that still failed after the queue's retries (M7.8a, M7_8_PLAN Q6, D-189). Never holds the
 * content or the address. The notice itself is already in the person's list in YTP. Kept 180 days.
 *
 * @property string $id
 * @property string $user_id
 * @property string $kind
 * @property ?string $subject_id
 * @property string $error
 * @property Carbon $failed_at
 */
class MentorshipNoticeFailure extends Model
{
    use HasUuids;

    public const KEEP_DAYS = 180;

    public $timestamps = false;

    protected $fillable = ['user_id', 'kind', 'subject_id', 'error', 'failed_at'];

    protected function casts(): array
    {
        return ['failed_at' => 'datetime'];
    }
}
