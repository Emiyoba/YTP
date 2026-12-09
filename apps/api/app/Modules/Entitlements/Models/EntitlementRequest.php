<?php

namespace App\Modules\Entitlements\Models;

use App\Modules\Opportunities\Models\Organisation;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * An organisation asking YTP for more (M5a §1.1, D-139, E7, E9). Decided once.
 *
 * @property string $id
 * @property string $organisation_id
 * @property string $feature
 * @property ?string $asked_by
 * @property string $reason
 * @property ?int $value_asked
 * @property string $status
 * @property ?string $decided_by
 * @property ?Carbon $decided_at
 * @property ?string $message
 * @property ?string $grant_id
 * @property Carbon $created_at
 */
class EntitlementRequest extends Model
{
    use HasUuids;

    public const OPEN = 'open';

    public const GRANTED = 'granted';

    public const DECLINED = 'declined';

    public const WITHDRAWN = 'withdrawn';

    /** E9: at most this many requests per organisation and feature in REQUEST_WINDOW_DAYS. */
    public const MAX_PER_WINDOW = 3;

    public const REQUEST_WINDOW_DAYS = 30;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['value_asked' => 'integer', 'decided_at' => 'datetime'];
    }

    public function definition(): BelongsTo
    {
        return $this->belongsTo(EntitlementDefinition::class, 'feature', 'code');
    }

    public function organisation(): BelongsTo
    {
        return $this->belongsTo(Organisation::class);
    }

    public function grant(): BelongsTo
    {
        return $this->belongsTo(EntitlementGrant::class, 'grant_id');
    }
}
