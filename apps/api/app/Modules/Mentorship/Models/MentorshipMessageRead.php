<?php

namespace App\Modules\Mentorship\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * When a person last read a mentorship's conversation (M7.8b, Q11, D-189). Only their own unread count comes
 * from it; the sender is never shown whether a message was read.
 *
 * @property string $id
 * @property string $mentorship_id
 * @property string $user_id
 * @property Carbon $last_read_at
 */
class MentorshipMessageRead extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $fillable = ['mentorship_id', 'user_id', 'last_read_at'];

    protected function casts(): array
    {
        return ['last_read_at' => 'datetime'];
    }
}
