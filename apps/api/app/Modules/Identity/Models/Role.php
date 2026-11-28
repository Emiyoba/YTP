<?php

namespace App\Modules\Identity\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * A role groups permissions and opens one workspace. Rows are reference data
 * synced from config/rbac.php by RbacSeeder.
 *
 * @property string $id
 * @property string $slug
 * @property string $name
 * @property string $description
 * @property string $workspace
 * @property int $rank
 * @property bool $self_registrable
 * @property bool $requestable
 */
class Role extends Model
{
    use HasUuids;

    protected $fillable = ['slug', 'name', 'description', 'workspace', 'rank', 'self_registrable', 'requestable'];

    protected function casts(): array
    {
        return ['rank' => 'integer', 'self_registrable' => 'boolean', 'requestable' => 'boolean'];
    }

    /** IAZ staff-level roles (they open the administration workspace). */
    public function isStaff(): bool
    {
        return $this->workspace === 'admin';
    }

    /** @return BelongsToMany<Permission, $this> */
    public function permissions(): BelongsToMany
    {
        return $this->belongsToMany(Permission::class);
    }

    /** @return BelongsToMany<User, $this> */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withPivot(['assigned_by', 'assigned_at']);
    }
}
