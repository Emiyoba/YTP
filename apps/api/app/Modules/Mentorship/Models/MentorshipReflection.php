<?php

namespace App\Modules\Mentorship\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A mentee's reflection (M7.5b §4.5). The mentor sees it only while it is shared; the mentee can share or
 * unshare it at any time. Deleted with the mentee's account.
 *
 * @property string $id
 * @property string $mentee_id
 * @property string $mentorship_id
 * @property ?string $session_id
 * @property string $body
 * @property bool $shared
 * @property ?Carbon $shared_at
 */
class MentorshipReflection extends Model
{
    use HasUuids;

    public const MAX_LENGTH = 2000;

    protected $fillable = ['mentee_id', 'mentorship_id', 'session_id', 'body', 'shared', 'shared_at'];

    protected function casts(): array
    {
        return ['shared' => 'boolean', 'shared_at' => 'datetime'];
    }
}
