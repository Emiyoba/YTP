<?php

namespace App\Modules\Learning\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One step in a certificate's history (M8.8). Append-only (database guard).
 *
 * @property string $id
 * @property string $certificate_id
 * @property string $event
 * @property ?string $actor_id
 * @property ?string $reason
 * @property Carbon $created_at
 */
class LearningCertificateEvent extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    protected $fillable = ['certificate_id', 'event', 'actor_id', 'reason'];
}
