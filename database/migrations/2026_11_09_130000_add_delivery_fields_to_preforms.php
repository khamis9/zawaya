<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('preforms', function (Blueprint $table) {
            // Place in the delivery team's day (1 = first). Null sorts last.
            $table->unsignedSmallInteger('delivery_position')->nullable();
            $table->text('delivery_note')->nullable();

            $table->index(['status', 'delivery_date']);
        });

        $this->giveSalesTheDeliveryUpdate();
    }

    public function down(): void
    {
        Schema::table('preforms', function (Blueprint $table) {
            $table->dropIndex(['status', 'delivery_date']);
            $table->dropColumn(['delivery_position', 'delivery_note']);
        });
    }

    /**
     * Sales may now edit the delivery schedule. The permission already exists,
     * so the seeder (which only hands out newly introduced permissions) would
     * never give it to a sales role created earlier. Fresh installs get it from
     * RoleName::defaultPermissions(). Nothing else in the matrix is touched.
     */
    private function giveSalesTheDeliveryUpdate(): void
    {
        $sales = Role::query()->where('name', 'sales')->where('guard_name', 'web')->first();
        $permission = Permission::query()->where('name', 'deliveries.update')->where('guard_name', 'web')->first();

        if ($sales !== null && $permission !== null) {
            $sales->givePermissionTo($permission);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
