<?php

namespace App\Modules\Mentorship\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A person in a session (M7.5a §4.1). One-to-one sessions have the mentor (organiser) and the mentee; group
 * sessions (M7.5b) invite several mentees. Only accepted participants receive the meeting link.
 *
 * @property string $id
 * @property string $session_id
 * @property ?string $user_id
 * @property string $role
 * @property string $response
 * @property ?Carbon $reminded_at
 */
class MentorshipSessionParticipant extends Model
{
    use HasUuids;

    public const ORGANISER = 'organiser';

    public const PARTICIPANT = 'participant';

    protected $fillable = ['session_id', 'user_id', 'role', 'response'];

    protected function casts(): array
    {
        return ['reminded_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
