<?php

namespace App\Modules\Mentorship\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Which mentorship emails a person gets (M7.8a, M7_8_PLAN Q3, D-189). Every mentorship notice is kept in the
 * person's mentorship notification list; email can be turned off by group. No row means email is on.
 * Session reminders and safety notices are always emailed.
 *
 * @property string $id
 * @property string $user_id
 * @property string $notice_group
 * @property bool $email
 */
class MentorshipNoticePreference extends Model
{
    use HasUuids;

    public const UPDATED_AT = 'updated_at';

    public const CREATED_AT = null;

    public const GROUPS = ['requests', 'sessions', 'work', 'materials', 'programmes', 'messages'];

    public const LABELS = [
        'requests' => 'Requests, offers and affiliations',
        'sessions' => 'Sessions: booked, proposed, changed or cancelled',
        'work' => 'Agreements, milestones and action items',
        'materials' => 'Materials and modules shared with you',
        'programmes' => 'Programmes: applications, places, matches and announcements',
        'messages' => 'New messages in a mentorship',
    ];

    /** Always emailed, whatever the preference: session reminders and safety notices (Q3). */
    public const ALWAYS_EMAILED = [
        'mentorship_session_reminder', 'mentorship_ended', 'programme_removed', 'programme_mentor_left', 'mentor_affiliation_ended',
        // M7.9a (T7, T8): moderation decisions and appeal outcomes.
        'mentorship_moderation', 'mentorship_appeal_decided',
    ];

    protected $fillable = ['user_id', 'notice_group', 'email'];

    protected function casts(): array
    {
        return ['email' => 'boolean'];
    }

    /** The group a mentorship notice kind belongs to. */
    public static function groupOf(string $kind): string
    {
        return match (true) {
            str_starts_with($kind, 'mentorship_session_') => 'sessions',
            str_starts_with($kind, 'mentorship_material_'), str_starts_with($kind, 'mentorship_module_') => 'materials',
            str_starts_with($kind, 'mentorship_message') => 'messages',
            str_starts_with($kind, 'programme_') => 'programmes',
            str_starts_with($kind, 'mentorship_request_'), str_starts_with($kind, 'mentorship_offer_'), str_starts_with($kind, 'mentor_affiliation_') => 'requests',
            default => 'work',
        };
    }

    /**
     * The channels for one person: the list always; email unless they turned the group off.
     *
     * @param  list<string>  $channels
     * @return list<string>
     */
    public static function channelsFor(object $notifiable, string $kind, array $channels): array
    {
        if (! in_array('mail', $channels, true) || ! $notifiable instanceof User || in_array($kind, self::ALWAYS_EMAILED, true)) {
            return $channels;
        }
        $off = self::where('user_id', $notifiable->id)->where('notice_group', self::groupOf($kind))->where('email', false)->exists();

        return $off ? array_values(array_diff($channels, ['mail'])) : $channels;
    }
}
