<?php

namespace App\Modules\Opportunities\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * An internal note on an application by a member of the organisation (M3.5). Never shown to the
 * applicant; deleted with the application or by anonymisation.
 *
 * @property string $id
 * @property string $application_id
 * @property ?string $author_id
 * @property string $body
 * @property Carbon $created_at
 */
class ApplicationNote extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    protected $guarded = [];

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }
}
