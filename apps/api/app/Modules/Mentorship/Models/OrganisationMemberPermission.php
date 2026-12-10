<?php

namespace App\Modules\Mentorship\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A mentorship key given to one organisation member (M7.3 §4.2, D-151). None is implied by membership or
 * by being an owner. Removed with the membership.
 *
 * @property string $id
 * @property string $organisation_member_id
 * @property string $permission
 * @property ?string $granted_by
 * @property Carbon $granted_at
 */
class OrganisationMemberPermission extends Model
{
    use HasUuids;

    public const ADMIN = 'mentorship.admin';

    public const COORDINATOR = 'mentorship.coordinator';

    public const PROGRAMME_MANAGER = 'mentorship.programme_manager';

    public const CONTENT_MANAGER = 'mentorship.content_manager';

    public const REPORTING = 'mentorship.reporting';

    public const KEYS = [self::ADMIN, self::COORDINATOR, self::PROGRAMME_MANAGER, self::CONTENT_MANAGER, self::REPORTING];

    public $timestamps = false;

    protected $fillable = ['organisation_member_id', 'permission', 'granted_by', 'granted_at'];

    protected function casts(): array
    {
        return ['granted_at' => 'datetime'];
    }
}
