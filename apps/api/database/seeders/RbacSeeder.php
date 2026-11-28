<?php

namespace Database\Seeders;

use App\Modules\Identity\Models\Permission;
use App\Modules\Identity\Models\Role;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Syncs roles and permissions from config/rbac.php into the database.
 * Idempotent: safe to run on every deployment.
 *   docker compose exec api php artisan db:seed --class=RbacSeeder
 */
class RbacSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function () {
            $permissions = collect(config('rbac.permissions'))->map(
                fn (string $description, string $slug) => Permission::updateOrCreate(
                    ['slug' => $slug],
                    ['description' => $description],
                ),
            );

            // Permissions removed from config are removed (and unlinked).
            Permission::whereNotIn('slug', $permissions->keys())->delete();

            foreach (config('rbac.roles') as $slug => $definition) {
                $role = Role::updateOrCreate(['slug' => $slug], [
                    'name' => $definition['name'],
                    'description' => $definition['description'],
                    'workspace' => $definition['workspace'],
                    'rank' => $definition['rank'],
                    'self_registrable' => $definition['self_registrable'],
                    'requestable' => $definition['requestable'] ?? false,
                ]);

                $role->permissions()->sync(
                    $permissions->only($definition['permissions'])->pluck('id')->all(),
                );
            }
        });

        $stale = Role::whereNotIn('slug', array_keys(config('rbac.roles')))->pluck('slug');
        if ($stale->isNotEmpty() && $this->command) {
            $this->command->warn('Roles in the database but not in config/rbac.php (not removed): '.$stale->implode(', '));
        }
    }
}
