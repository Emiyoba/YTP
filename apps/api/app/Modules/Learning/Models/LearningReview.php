<?php

namespace App\Modules\Learning\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One reviewer's turn with a submitted course version (M8.4, V7 to V9): taken (`claimed_at`), then decided, given
 * back, taken over, or ended because the author withdrew. At most one open review per version.
 *
 * @property string $id
 * @property string $version_id
 * @property ?string $reviewer_id
 * @property Carbon $claimed_at
 * @property ?string $decision
 * @property ?string $message
 * @property ?array<string, bool> $checklist
 * @property ?Carbon $decided_at
 * @property-read ?User $reviewer
 * @property-read LearningCourseVersion $version
 */
class LearningReview extends Model
{
    use HasUuids;

    public const APPROVED = 'approved';

    public const CHANGES_REQUESTED = 'changes_requested';

    public const REJECTED = 'rejected';

    /** V9: what a reviewer confirms before approving. Wording is [Legal]. */
    public const CHECKLIST = [
        'accurate' => 'The course is accurate and honest about what it offers.',
        'safe' => 'Nothing in it is harmful, hateful or sexual.',
        'no_collection' => 'It doesn\'t ask learners for contact details, money or documents.',
        'fits' => 'Its files, videos and links fit the course.',
        'summaries' => 'Video summaries are useful without the video.',
        'rights' => 'Rights are declared and nothing looks copied without permission.',
    ];

    protected $fillable = ['version_id', 'reviewer_id', 'claimed_at', 'decision', 'message', 'checklist', 'decided_at'];

    protected function casts(): array
    {
        return ['claimed_at' => 'datetime', 'decided_at' => 'datetime', 'checklist' => 'array'];
    }

    /** @return BelongsTo<User, $this> */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewer_id');
    }

    /** @return BelongsTo<LearningCourseVersion, $this> */
    public function version(): BelongsTo
    {
        return $this->belongsTo(LearningCourseVersion::class, 'version_id');
    }
}
