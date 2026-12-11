<?php

namespace App\Modules\Mentorship\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A suggested milestone written by a programme's managers (M7.7b, P12, D-179). A programme mentor adopts it
 * into a goal, where it becomes an ordinary planned milestone; the mentee still confirms it (H23).
 *
 * @property string $id
 * @property string $programme_id
 * @property string $title
 * @property ?string $done_means
 * @property ?int $suggested_week
 * @property int $position
 * @property ?string $created_by
 * @property ?Carbon $archived_at
 */
class MentorshipProgrammeMilestoneTemplate extends Model
{
    use HasUuids;

    public const MAX_PER_PROGRAMME = 30;

    protected $table = 'mentorship_programme_milestone_templates';

    protected $fillable = ['programme_id', 'title', 'done_means', 'suggested_week', 'position', 'created_by'];

    protected function casts(): array
    {
        return ['archived_at' => 'datetime', 'suggested_week' => 'integer', 'position' => 'integer'];
    }
}
