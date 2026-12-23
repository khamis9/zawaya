<?php

use App\Enums\PermissionName;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    /**
     * The factory role never sees prices, costs, totals or balances, so it
     * can no longer hold a permission that opens them. Takes them away from an
     * existing factory role (the roles matrix refuses them from now on).
     */
    public function up(): void
    {
        $factory = Role::query()->where('name', 'factory')->where('guard_name', 'web')->first();

        if ($factory !== null) {
            $held = Permission::query()
                ->where('guard_name', 'web')
                ->whereIn('name', PermissionName::forbiddenForFactory())
                ->get();

            $factory->revokePermissionTo($held);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // The permissions are not given back: a role's matrix is the administrator's to edit.
    }
};
