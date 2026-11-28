<?php

namespace App\Modules\Talent\Moderation\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** An owner's appeal against a restriction of one entry. Keeps a wording snapshot (redactable). The case reference is pseudonymous and never an access key. (M2_PLAN §1c) */
class ModerationAppeal extends Model
{
    use HasUuids;

    protected $table = 'moderation_appeals';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['decided_at' => 'datetime', 'anonymised_at' => 'datetime', 'redacted_at' => 'datetime'];
    }
}
