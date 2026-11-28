<?php

namespace App\Modules\Talent\Moderation\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** A documented, audited reveal of an appellant's identity, with its owner notice state. (M2_PLAN §1c) */
class ModerationIdentityAccess extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $table = 'moderation_identity_access';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime', 'delay_review_due_at' => 'datetime', 'notified_at' => 'datetime', 'not_deliverable_at' => 'datetime'];
    }
}
