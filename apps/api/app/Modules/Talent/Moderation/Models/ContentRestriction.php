<?php

namespace App\Modules\Talent\Moderation\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A global restriction on one exact normalised custom wording (M2_PLAN §1c,
 * D-076). Holds no user identifiers. Lifting keeps the row; restricting the
 * same wording again creates a new row.
 *
 * @property string $id
 * @property string $kind
 * @property string $term_key
 * @property string $reason
 * @property ?string $internal_note
 * @property string $status
 * @property ?string $restricted_by
 * @property Carbon $restricted_at
 * @property ?string $lifted_by
 * @property ?Carbon $lifted_at
 */
class ContentRestriction extends Model
{
    use HasUuids;

    public const KINDS = ['skill', 'language'];

    public const REASONS = ['abusive', 'discriminatory', 'sexually_explicit', 'threatening', 'other'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['restricted_at' => 'datetime', 'lifted_at' => 'datetime'];
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }
}
