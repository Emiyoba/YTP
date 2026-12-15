<?php

namespace App\Modules\Learning\Models;

use App\Models\User;
use App\Modules\Opportunities\Models\Organisation;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A learning provider (M8.2, M8_1_DESIGN §11, D-214): an organisation approved by YTP staff, or an individual
 * trainer holding the Training Partner role (approved at once, Z6). Exactly one owner (database CHECK).
 *
 * @property string $id
 * @property ?string $organisation_id
 * @property ?string $user_id
 * @property string $public_name
 * @property ?string $about
 * @property string $status
 * @property ?string $requested_by
 * @property ?string $decided_by
 * @property ?Carbon $decided_at
 * @property ?string $reason
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read ?Organisation $organisation
 * @property-read ?User $user
 */
class LearningProvider extends Model
{
    use HasUuids;

    public const REQUESTED = 'requested';

    public const APPROVED = 'approved';

    public const REFUSED = 'refused';

    public const SUSPENDED = 'suspended';

    public const WITHDRAWN = 'withdrawn';

    public const STATUSES = [self::REQUESTED, self::APPROVED, self::REFUSED, self::SUSPENDED, self::WITHDRAWN];

    /** States from which the owner may ask again (organisations) or reopen (trainers). */
    public const ENDED = [self::REFUSED, self::WITHDRAWN];

    protected $fillable = ['organisation_id', 'user_id', 'public_name', 'about', 'status', 'requested_by', 'decided_by', 'decided_at', 'reason'];

    protected function casts(): array
    {
        return ['decided_at' => 'datetime'];
    }

    /** @return BelongsTo<Organisation, $this> */
    public function organisation(): BelongsTo
    {
        return $this->belongsTo(Organisation::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<LearningProviderEvent, $this> */
    public function events(): HasMany
    {
        return $this->hasMany(LearningProviderEvent::class);
    }

    public function isTrainer(): bool
    {
        return $this->user_id !== null;
    }
}
