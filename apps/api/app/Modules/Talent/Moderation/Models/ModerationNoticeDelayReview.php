<?php

namespace App\Modules\Talent\Moderation\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Append-only history of each 30-day continuation of a delayed identity notice. (M2_PLAN §1c) */
class ModerationNoticeDelayReview extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $table = 'moderation_notice_delay_reviews';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['reviewed_at' => 'datetime', 'next_review_due_at' => 'datetime'];
    }
}
