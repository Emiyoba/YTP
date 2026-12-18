<?php

namespace App\Modules\Learning\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Which learning emails a person gets (M8.10, N2, N3, D-262). Every learning notice is kept in the person's learning
 * notification list; email can be turned off by group. No row means email is on. Some kinds are always emailed.
 *
 * @property string $id
 * @property string $user_id
 * @property string $notice_group
 * @property bool $email
 */
class LearningNoticePreference extends Model
{
    use HasUuids;

    public const UPDATED_AT = 'updated_at';

    public const CREATED_AT = null;

    public const GROUPS = ['courses', 'progress', 'cohorts', 'providing'];

    public const LABELS = [
        'courses' => 'Courses: enrolled, new versions, access ending, paused or closing',
        'progress' => 'Progress: completions, certificates and quiz results',
        'cohorts' => 'Cohort invitations',
        'providing' => 'Courses you provide: reviews and decisions',
    ];

    /** N3: always emailed, whatever the preference. */
    public const ALWAYS_EMAILED = [
        'learning_moderation', 'learning_appeal_decided',
        'learning_certificate_revoked', 'learning_certificate_reissued', 'learning_certificate_appeal_decided',
        'learning_cohort_invited',
    ];

    protected $fillable = ['user_id', 'notice_group', 'email'];

    protected function casts(): array
    {
        return ['email' => 'boolean'];
    }

    /** The group a learning notice kind belongs to. */
    public static function groupOf(string $kind): string
    {
        return match (true) {
            str_starts_with($kind, 'learning_cohort_') => 'cohorts',
            str_starts_with($kind, 'learning_course_') && in_array(substr($kind, 16), ['approved', 'changes_requested', 'rejected'], true),
            str_starts_with($kind, 'learning_provider_') => 'providing',
            in_array($kind, ['learning_completed', 'learning_quiz_result', 'learning_certificate_issued'], true) => 'progress',
            default => 'courses',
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
