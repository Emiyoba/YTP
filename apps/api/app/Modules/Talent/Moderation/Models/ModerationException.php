<?php

namespace App\Modules\Talent\Moderation\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** A per-entry visibility exception: tied to one restriction, one entry and the HMAC of the exact appealed wording (D-077). Never reactivated once ended. (M2_PLAN §1c) */
class ModerationException extends Model
{
    use HasUuids;

    protected $table = 'moderation_exceptions';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['granted_at' => 'datetime', 'ended_at' => 'datetime'];
    }
}
