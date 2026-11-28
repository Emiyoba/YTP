<?php

namespace App\Modules\Talent\Moderation\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** A two-person redaction request. Never contains the wording. (M2_PLAN §1c) */
class ModerationRedactionRequest extends Model
{
    use HasUuids;

    protected $table = 'moderation_redaction_requests';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['requested_at' => 'datetime', 'decided_at' => 'datetime'];
    }
}
