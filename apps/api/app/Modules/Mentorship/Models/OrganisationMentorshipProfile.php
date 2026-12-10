<?php

namespace App\Modules\Mentorship\Models;

use App\Modules\Opportunities\Models\Organisation;
use App\Modules\Talent\Models\Language;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Carbon;

/**
 * What an organisation offers or supports in mentorship (M7.3). Shown (from M7.4) only while published and
 * the organisation is verified and not suspended (J2, J3).
 *
 * @property string $id
 * @property string $organisation_id
 * @property ?string $summary
 * @property ?string $how_we_mentor
 * @property string $status
 * @property ?string $hidden_reason
 * @property ?Carbon $published_at
 */
class OrganisationMentorshipProfile extends Model
{
    use HasUuids;

    public const DRAFT = 'draft';

    public const PUBLISHED = 'published';

    public const HIDDEN = 'hidden';

    public const MAX_TOPICS = 8;

    public const MAX_LANGUAGES = 10;

    protected $fillable = ['organisation_id', 'summary', 'how_we_mentor'];

    protected $attributes = ['status' => self::DRAFT];

    protected function casts(): array
    {
        return ['published_at' => 'datetime'];
    }

    /** @return BelongsTo<Organisation, $this> */
    public function organisation(): BelongsTo
    {
        return $this->belongsTo(Organisation::class);
    }

    /** @return BelongsToMany<MentorTopic, $this> */
    public function topics(): BelongsToMany
    {
        return $this->belongsToMany(MentorTopic::class, 'organisation_mentorship_profile_topics')->orderBy('sort_order');
    }

    /** @return BelongsToMany<Language, $this> */
    public function languages(): BelongsToMany
    {
        return $this->belongsToMany(Language::class, 'organisation_mentorship_profile_languages')->orderBy('name');
    }
}
