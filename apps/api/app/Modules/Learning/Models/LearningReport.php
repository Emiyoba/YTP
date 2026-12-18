<?php

namespace App\Modules\Learning\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A report about a course, an item or a provider (M8.10, N6, N7, D-262). The provider never learns who reported.
 * Kept: never deleted (database guard).
 *
 * @property string $id
 * @property ?string $reporter_id
 * @property string $target_type
 * @property string $target_id
 * @property ?string $course_id
 * @property ?string $provider_id
 * @property ?string $organisation_id
 * @property string $reason
 * @property ?string $details
 * @property string $status
 * @property ?string $handled_by
 * @property ?Carbon $handled_at
 * @property Carbon $created_at
 */
class LearningReport extends Model
{
    use HasUuids;

    public const OPEN = 'open';

    public const ACTIONED = 'actioned';

    public const DISMISSED = 'dismissed';

    public const TARGETS = ['course', 'item', 'provider'];

    public const REASONS = [
        'harmful' => 'Harmful or unsafe',
        'inappropriate' => 'Inappropriate',
        'misleading' => 'False or misleading',
        'spam' => 'Spam or a scam',
        'copyright' => "Someone else's work used without permission",
        'other' => 'Something else',
    ];

    /** N7: these reasons need details. */
    public const DETAILS_NEEDED = ['copyright', 'other'];

    public const PER_DAY = 10;

    public const MAX_DETAILS = 2000;

    protected $fillable = ['reporter_id', 'target_type', 'target_id', 'course_id', 'provider_id', 'organisation_id', 'reason', 'details', 'status'];

    protected function casts(): array
    {
        return ['handled_at' => 'datetime'];
    }

    public function isOpen(): bool
    {
        return $this->status === self::OPEN;
    }

    /** @return BelongsTo<User, $this> */
    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reporter_id');
    }

    /** @return BelongsTo<User, $this> */
    public function handler(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handled_by');
    }

    /** @return BelongsTo<LearningCourse, $this> */
    public function course(): BelongsTo
    {
        return $this->belongsTo(LearningCourse::class, 'course_id');
    }

    /** @return BelongsTo<LearningProvider, $this> */
    public function provider(): BelongsTo
    {
        return $this->belongsTo(LearningProvider::class, 'provider_id');
    }
}
