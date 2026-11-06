<?php

namespace Database\Seeders;

use App\Enums\PermissionName;
use App\Enums\RoleName;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RolesAndPermissionsSeeder extends Seeder
{
    /**
     * Create every permission and role without undoing an admin's matrix edits.
     *
     * - Admin always holds every permission.
     * - Other roles get their defaults when the role is first created, and later
     *   only the defaults for permissions introduced since the last run.
     */
    public function run(): void
    {
        $registrar = app(PermissionRegistrar::class);
        $registrar->forgetCachedPermissions();

        $newPermissions = [];

        foreach (PermissionName::cases() as $permission) {
            if (Permission::query()->where('name', $permission->value)->where('guard_name', 'web')->doesntExist()) {
                $newPermissions[] = $permission->value;
            }

            Permission::findOrCreate($permission->value, 'web');
        }

        $registrar->forgetCachedPermissions();

        foreach (RoleName::cases() as $roleName) {
            $isNewRole = Role::query()->where('name', $roleName->value)->where('guard_name', 'web')->doesntExist();
            $role = Role::findOrCreate($roleName->value, 'web');
            $defaults = array_map(fn (PermissionName $permission): string => $permission->value, $roleName->defaultPermissions());

            if ($roleName === RoleName::Admin || $isNewRole) {
                $role->syncPermissions($defaults);

                continue;
            }

            $role->givePermissionTo(array_values(array_intersect($defaults, $newPermissions)));
        }

        $registrar->forgetCachedPermissions();
    }
}
