<?php

namespace App\Modules\Talent\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A referee (D-096): optional, at most five per user, owner-only. Shown only on CVs the owner
 * chooses to include them on. Third-party personal data: the youth confirms the referee's
 * permission each time the details are saved.
 *
 * @property string $id
 * @property string $user_id
 * @property string $full_name
 * @property ?string $job_title
 * @property ?string $organisation
 * @property ?string $relationship
 * @property ?string $phone
 * @property ?string $email
 * @property Carbon $permission_confirmed_at
 * @property int $position
 */
class TalentReferee extends Model
{
    use HasUuids;

    protected $table = 'talent_referees';

    public const MAX_PER_USER = 5;

    protected $fillable = ['full_name', 'job_title', 'organisation', 'relationship', 'phone', 'email', 'permission_confirmed_at'];

    protected function casts(): array
    {
        return ['position' => 'integer', 'permission_confirmed_at' => 'datetime'];
    }
}
