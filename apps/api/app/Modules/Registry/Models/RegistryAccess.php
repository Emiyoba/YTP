<?php

namespace App\Modules\Registry\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One registry access (D-098): a search, profile access or document access, granted or denied.
 * Append-only (database trigger). The staff account is internal; young people see the role only (D-091).
 *
 * @property string $id
 * @property string $actor_id
 * @property ?string $actor_role
 * @property ?string $subject_user_id
 * @property string $resource_type
 * @property ?string $resource_id
 * @property ?string $reason_category
 * @property ?string $reason
 * @property string $outcome
 * @property Carbon $created_at
 */
class RegistryAccess extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    public const SEARCH = 'search';

    public const PROFILE = 'profile';

    public const DOCUMENT = 'document';

    public const GRANTED = 'granted';

    public const DENIED = 'denied';

    protected $table = 'registry_access_log';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }
}
