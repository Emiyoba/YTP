<?php

namespace App\Modules\Opportunities\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * The hourly email grouping for one person and posting (M3.10.1, D-134 T2). The application that opens
 * the window is emailed at once; `applications` counts the later ones, emailed together when the
 * window ends.
 *
 * @property string $id
 * @property string $user_id
 * @property string $posting_id
 * @property Carbon $window_starts_at
 * @property Carbon $window_ends_at
 * @property int $applications
 * @property ?Carbon $sent_at
 */
class ApplicationEmailBatch extends Model
{
    use HasUuids;

    public const WINDOW_MINUTES = 60;

    public const UPDATED_AT = null;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['window_starts_at' => 'datetime', 'window_ends_at' => 'datetime', 'sent_at' => 'datetime', 'applications' => 'integer'];
    }
}
