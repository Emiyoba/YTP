<?php

namespace App\Modules\Mentorship\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * The mentee's work on one item of an assigned module (M7.6b, N8): done, and for a reflection question an
 * answer the mentee chooses whether to share. Goes with the mentee's account.
 *
 * @property string $id
 * @property string $assignment_id
 * @property string $item_id
 * @property string $mentee_id
 * @property ?Carbon $done_at
 * @property ?string $answer
 * @property bool $answer_shared
 * @property ?Carbon $shared_at
 */
class MentorshipModuleItemProgress extends Model
{
    use HasUuids;

    protected $table = 'mentorship_module_item_progress';

    protected $fillable = ['assignment_id', 'item_id', 'mentee_id', 'done_at', 'answer', 'answer_shared', 'shared_at'];

    protected function casts(): array
    {
        return ['done_at' => 'datetime', 'answer_shared' => 'boolean', 'shared_at' => 'datetime'];
    }
}
