<?php

namespace App\Modules\Talent\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A youth's personal talent profile (M2). Private by default; `visibility` is
 * not fillable and changes only through PrivacyService (D-040).
 *
 * @property string $id
 * @property string $user_id
 * @property string $category
 * @property ?string $headline
 * @property ?string $bio
 * @property ?string $province_id
 * @property ?string $district_id
 * @property ?string $town
 * @property string $availability
 * @property ?string $availability_note
 * @property list<string> $open_to
 * @property string $visibility
 */
class TalentProfile extends Model
{
    use HasUuids;

    public const CATEGORIES = ['student', 'intern', 'graduate', 'professional'];

    public const AVAILABILITY = ['immediately', 'within_1_month', 'within_3_months', 'not_available'];

    public const OPEN_TO = ['jobs', 'internships', 'attachments', 'volunteering'];

    public const PRIVATE = 'private';

    public const DISCOVERABLE = 'discoverable';

    protected $fillable = [
        'category', 'headline', 'bio', 'province_id', 'town', 'availability', 'availability_note', 'open_to',
    ];

    protected $attributes = ['visibility' => self::PRIVATE, 'open_to' => '[]'];

    protected function casts(): array
    {
        return ['open_to' => 'array'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Province, $this> */
    public function province(): BelongsTo
    {
        return $this->belongsTo(Province::class);
    }

    /** @return BelongsToMany<Industry, $this> */
    public function industries(): BelongsToMany
    {
        return $this->belongsToMany(Industry::class, 'talent_profile_industries');
    }

    /** @return HasMany<TalentCareerInterest, $this> */
    public function careerInterests(): HasMany
    {
        return $this->hasMany(TalentCareerInterest::class)->orderBy('position');
    }
}
