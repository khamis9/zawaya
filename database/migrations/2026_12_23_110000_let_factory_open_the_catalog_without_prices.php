<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    /**
     * The factory role opens the models catalog but never sees a price in it
     * (`User::seesPrices()`). It gets `models.view` and loses create, update
     * and delete (the edit form has prices).
     */
    public function up(): void
    {
        $factory = Role::query()->where('name', 'factory')->where('guard_name', 'web')->first();

        if ($factory !== null) {
            $view = Permission::query()->where('name', 'models.view')->where('guard_name', 'web')->first();

            if ($view !== null) {
                $factory->givePermissionTo($view);
            }

            $factory->revokePermissionTo(
                Permission::query()->where('guard_name', 'web')->whereIn('name', ['models.create', 'models.update', 'models.delete'])->get(),
            );
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // A role's matrix is the administrator's to edit: nothing is given back or taken away.
    }
};
