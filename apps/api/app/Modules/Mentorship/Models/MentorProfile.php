<?php

namespace App\Modules\Mentorship\Models;

use App\Models\User;
use App\Modules\Talent\Models\Industry;
use App\Modules\Talent\Models\Language;
use App\Modules\Talent\Models\Skill;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A person's mentor profile (M7.2, M7_1_DESIGN §9, D-146). One per account; only holders of the Mentor
 * role create one (D-030, H2). Shown in discovery (M7.4) only when published and opted in.
 *
 * @property string $id
 * @property string $user_id
 * @property ?string $headline
 * @property ?string $bio
 * @property ?string $experience_band
 * @property int $max_active_mentees
 * @property bool $accepting_mentees
 * @property bool $discoverable
 * @property string $status
 * @property ?string $paused_reason
 * @property ?Carbon $published_at
 * @property ?string $hidden_reason
 */
class MentorProfile extends Model
{
    use HasUuids;

    public const DRAFT = 'draft';

    public const PUBLISHED = 'published';

    public const PAUSED = 'paused';

    public const HIDDEN = 'hidden';

    public const ARCHIVED = 'archived';

    public const EXPERIENCE = ['under_2', '2_to_5', '5_to_10', 'over_10'];

    public const MAX_SKILLS = 15;

    public const MAX_INDUSTRIES = 5;

    public const MAX_LANGUAGES = 10;

    public const MAX_TOPICS = 8;

    public const MAX_AVAILABILITY_RULES = 14;

    protected $fillable = ['user_id', 'headline', 'bio', 'experience_band', 'max_active_mentees', 'accepting_mentees', 'discoverable', 'session_minutes'];

    protected $attributes = ['status' => self::DRAFT, 'max_active_mentees' => 3, 'accepting_mentees' => true, 'discoverable' => false];

    protected function casts(): array
    {
        return [
            'max_active_mentees' => 'integer',
            'session_minutes' => 'integer',
            'accepting_mentees' => 'boolean',
            'discoverable' => 'boolean',
            'published_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsToMany<Skill, $this> */
    public function skills(): BelongsToMany
    {
        return $this->belongsToMany(Skill::class, 'mentor_profile_skills')->withPivot('position')->orderByPivot('position');
    }

    /** @return BelongsToMany<Industry, $this> */
    public function industries(): BelongsToMany
    {
        return $this->belongsToMany(Industry::class, 'mentor_profile_industries')->withPivot('position')->orderByPivot('position');
    }

    /** @return BelongsToMany<Language, $this> */
    public function languages(): BelongsToMany
    {
        return $this->belongsToMany(Language::class, 'mentor_profile_languages')->withPivot('position')->orderByPivot('position');
    }

    /** @return BelongsToMany<MentorTopic, $this> */
    public function topics(): BelongsToMany
    {
        return $this->belongsToMany(MentorTopic::class, 'mentor_profile_topics')->orderBy('sort_order');
    }

    /** @return HasMany<MentorAvailabilityRule, $this> */
    public function availability(): HasMany
    {
        return $this->hasMany(MentorAvailabilityRule::class)->orderBy('weekday')->orderBy('starts_at');
    }

    /** @return HasMany<MentorDayOff, $this> */
    public function daysOff(): HasMany
    {
        return $this->hasMany(MentorDayOff::class)->orderBy('day');
    }
}
