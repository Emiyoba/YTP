<?php

namespace App\Modules\Entitlements\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A feature in the catalogue with its free default (M5a, D-139). Set by migrations only (E6).
 *
 * @property string $code
 * @property string $name
 * @property string $description
 * @property string $kind boolean or limit
 * @property string $subject person or organisation
 * @property int $free_value
 * @property ?string $period rolling_24h, day or month (limits only)
 * @property int $max_value
 * @property ?string $unit
 */
class EntitlementDefinition extends Model
{
    public const LIMIT = 'limit';

    public const BOOLEAN = 'boolean';

    public const PERSON = 'person';

    public const ORGANISATION = 'organisation';

    public const ROLLING_24H = 'rolling_24h';

    public const DAY = 'day';

    public const MONTH = 'month';

    protected $primaryKey = 'code';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['free_value' => 'integer', 'max_value' => 'integer'];
    }

    /** "in any 24 hours", "a day", "a month": how the period reads in a sentence. */
    public function periodText(): string
    {
        return match ($this->period) {
            self::ROLLING_24H => 'in any 24 hours',
            self::DAY => 'a day',
            self::MONTH => 'a month',
            default => '',
        };
    }
}
