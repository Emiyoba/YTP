<?php

namespace App\Modules\Opportunities\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A posting alerted or recommended to a person, once (M3.9.1, D-128 J4; M3.10, D-134). Records how it
 * was found (saved search or profile) and sent (straight away or in the daily round), and whether its
 * email waits for the next morning because the daily email limit was reached (T4). Otherwise never
 * changed.
 *
 * @property string $id
 * @property string $user_id
 * @property string $posting_id
 * @property ?string $saved_search_id
 * @property string $source
 * @property string $channel
 * @property bool $emailed
 * @property bool $email_pending
 */
class JobAlertDelivery extends Model
{
    use HasUuids;

    public const ALERT = 'alert';

    public const RECOMMENDATION = 'recommendation';

    public const UPDATED_AT = null;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['emailed' => 'boolean', 'email_pending' => 'boolean'];
    }
}
