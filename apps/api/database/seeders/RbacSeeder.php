<?php

namespace Database\Seeders;

use App\Modules\Audit\AuditLogger;
use App\Modules\Identity\Models\Permission;
use App\Modules\Identity\Models\Role;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Syncs roles and permissions from config/rbac.php into the database.
 * Idempotent: safe to run on every deployment.
 *   docker compose exec api php artisan db:seed --class=RbacSeeder
 *
 * A run that changes anything writes one `rbac.synced` audit entry naming the roles and permissions
 * added or removed (D-098), so permission changes are traceable as well as role assignments.
 */
class RbacSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function () {
            $before = $this->snapshot();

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

            $changes = $this->changes($before, $this->snapshot());
            if ($changes !== []) {
                app(AuditLogger::class)->record('rbac.synced', metadata: $changes);
            }
        });

        $stale = Role::whereNotIn('slug', array_keys(config('rbac.roles')))->pluck('slug');
        if ($stale->isNotEmpty() && $this->command) {
            $this->command->warn('Roles in the database but not in config/rbac.php (not removed): '.$stale->implode(', '));
        }
    }

    /** @return array{permissions: list<string>, roles: array<string, list<string>>} */
    private function snapshot(): array
    {
        return [
            'permissions' => Permission::orderBy('slug')->pluck('slug')->all(),
            'roles' => Role::with('permissions')->orderBy('slug')->get()
                ->mapWithKeys(fn (Role $r) => [$r->slug => $r->permissions->pluck('slug')->sort()->values()->all()])
                ->all(),
        ];
    }

    /**
     * @param  array{permissions: list<string>, roles: array<string, list<string>>}  $before
     * @param  array{permissions: list<string>, roles: array<string, list<string>>}  $after
     * @return array<string, mixed>
     */
    private function changes(array $before, array $after): array
    {
        $changes = array_filter([
            'permissions_added' => array_values(array_diff($after['permissions'], $before['permissions'])),
            'permissions_removed' => array_values(array_diff($before['permissions'], $after['permissions'])),
            'roles_added' => array_values(array_diff(array_keys($after['roles']), array_keys($before['roles']))),
        ]);

        $grants = [];
        foreach ($after['roles'] as $role => $slugs) {
            $old = $before['roles'][$role] ?? [];
            $diff = array_filter([
                'added' => array_values(array_diff($slugs, $old)),
                'removed' => array_values(array_diff($old, $slugs)),
            ]);
            if ($diff !== []) {
                $grants[$role] = $diff;
            }
        }
        if ($grants !== []) {
            $changes['role_permissions'] = $grants;
        }

        return $changes;
    }
}
