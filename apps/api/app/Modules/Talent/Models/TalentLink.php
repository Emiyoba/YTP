<?php

namespace App\Modules\Talent\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A profile link (D-084): https only, never fetched by the server. Owner-only.
 *
 * @property string $id
 * @property string $user_id
 * @property string $kind
 * @property string $label
 * @property string $url
 * @property int $position
 */
class TalentLink extends Model
{
    use HasUuids;

    protected $table = 'talent_links';

    public const KINDS = ['portfolio', 'linkedin', 'github', 'website', 'other'];

    public const MAX_PER_USER = 10;

    protected $fillable = ['kind', 'label', 'url'];

    protected function casts(): array
    {
        return ['position' => 'integer'];
    }
}
