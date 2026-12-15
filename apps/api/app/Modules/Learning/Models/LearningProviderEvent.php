<?php

namespace App\Modules\Learning\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One step in a learning provider's history (M8.2). Append-only: a database trigger refuses changes, except
 * clearing the actor when their account is deleted.
 *
 * @property string $id
 * @property string $learning_provider_id
 * @property ?string $actor_id
 * @property string $event
 * @property ?string $from_status
 * @property ?string $to_status
 * @property ?string $reason
 * @property Carbon $created_at
 */
class LearningProviderEvent extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    protected $fillable = ['learning_provider_id', 'actor_id', 'event', 'from_status', 'to_status', 'reason'];
}
