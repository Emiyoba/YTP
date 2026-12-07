<?php

namespace App\Modules\Opportunities\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** A posting alerted to a person, once (M3.9.1, D-128 J4). Never changed. */
class JobAlertDelivery extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    protected $guarded = [];
}
