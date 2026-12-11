<?php

namespace App\Modules\Mentorship\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * The mentee's use of a shared item (M7.6a, N12): when they first opened it and marked it done. The mentor
 * sees both, and the mentee is told so.
 *
 * @property string $id
 * @property string $share_id
 * @property string $mentee_id
 * @property ?Carbon $first_opened_at
 * @property ?Carbon $done_at
 */
class MentorshipMaterialProgress extends Model
{
    use HasUuids;

    protected $table = 'mentorship_material_progress';

    protected $fillable = ['share_id', 'mentee_id', 'first_opened_at', 'done_at'];

    protected function casts(): array
    {
        return ['first_opened_at' => 'datetime', 'done_at' => 'datetime'];
    }
}
