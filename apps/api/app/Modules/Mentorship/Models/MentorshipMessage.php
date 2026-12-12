<?php

namespace App\Modules\Mentorship\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A message in a mentorship's one conversation, between its mentor and mentee only (M7.8b, Q7, Q8, D-189).
 * Text only, never edited. The sender may withdraw it within 5 minutes; both then see "Message withdrawn" and
 * the text is kept for safeguarding (M7.9). A deleted sender shows as "Deleted account".
 *
 * @property string $id
 * @property string $mentorship_id
 * @property ?string $sender_id
 * @property string $body
 * @property Carbon $sent_at
 * @property ?Carbon $withdrawn_at
 */
class MentorshipMessage extends Model
{
    use HasUuids;

    public $timestamps = false;

    public const MAX_LENGTH = 2000;

    public const WITHDRAW_MINUTES = 5;

    /** At most this many messages an hour per person (Q8). */
    public const PER_HOUR = 60;

    /** The conversation shows at most this many of the latest messages. */
    public const SHOWN = 200;

    /** An email about new messages at most once per conversation in this many hours (Q10). */
    public const EMAIL_HOURS = 6;

    protected $fillable = ['mentorship_id', 'sender_id', 'body', 'sent_at'];

    protected function casts(): array
    {
        return ['sent_at' => 'datetime', 'withdrawn_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_id');
    }

    /** @return BelongsTo<Mentorship, $this> */
    public function mentorship(): BelongsTo
    {
        return $this->belongsTo(Mentorship::class);
    }
}
