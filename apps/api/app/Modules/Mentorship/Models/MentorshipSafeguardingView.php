<?php

namespace App\Modules\Mentorship\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One section of a reported mentorship that a safeguarding officer opened while the report was open (M7.9a, T6,
 * D-199). Append-only. Private notes are never a section (H30).
 *
 * @property int $id
 * @property string $report_id
 * @property ?string $viewer_id
 * @property string $section
 * @property Carbon $viewed_at
 */
class MentorshipSafeguardingView extends Model
{
    public $timestamps = false;

    public const SECTIONS = ['messages', 'agreement', 'milestones', 'sessions', 'shared_notes', 'action_items', 'reflections'];

    protected $fillable = ['report_id', 'viewer_id', 'section', 'viewed_at'];

    protected function casts(): array
    {
        return ['viewed_at' => 'datetime'];
    }
}
