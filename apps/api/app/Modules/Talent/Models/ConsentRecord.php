<?php

namespace App\Modules\Talent\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * Append-only consent evidence (D-043): no IP address or user agent.
 * Changes are refused here and by a database trigger.
 *
 * @property string $id
 * @property string $user_id
 * @property string $purpose
 * @property string $policy_version
 * @property string $policy_text_sha256
 * @property string $action
 * @property string $channel
 * @property Carbon $created_at
 */
class ConsentRecord extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    public const GRANTED = 'granted';

    public const WITHDRAWN = 'withdrawn';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Consent records cannot be changed.'));
        static::deleting(fn () => throw new LogicException('Consent records cannot be deleted.'));
    }
}
