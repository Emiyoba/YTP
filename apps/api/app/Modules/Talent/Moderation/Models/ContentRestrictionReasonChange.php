<?php

namespace App\Modules\Talent\Moderation\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Append-only history of a restriction's reason corrections (D-077). (M2_PLAN §1c) */
class ContentRestrictionReasonChange extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $table = 'content_restriction_reason_changes';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['changed_at' => 'datetime'];
    }
}
