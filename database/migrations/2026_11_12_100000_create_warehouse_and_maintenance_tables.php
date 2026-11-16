<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    /**
     * The warehouse (المستودع): a "received in warehouse" stamp on preforms
     * (customer orders waiting for delivery) and ready stock that belongs to
     * no customer. Maintenance (الصيانة): after-sales requests with no cost.
     * Nothing here is hard-deleted by staff: records are archived or cancelled.
     */
    public function up(): void
    {
        Schema::table('preforms', function (Blueprint $table) {
            // The goods for this preform are in the warehouse since this date.
            $table->date('warehouse_received_on')->nullable();
            $table->text('warehouse_note')->nullable();
            $table->foreignId('warehouse_received_by')->nullable()->constrained('users')->nullOnDelete();

            $table->index(['status', 'warehouse_received_on']);
        });

        Schema::create('stock_items', function (Blueprint $table) {
            $table->id();
            // A model from the catalogue, or none for free text. The name is
            // always stored, so it survives a renamed or removed model.
            $table->foreignId('furniture_model_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('name', 200);
            $table->unsignedInteger('quantity')->default(1);
            // What the quantity is made of ("3-seater, 2-seater, pouf"), free text.
            $table->string('contents', 500)->nullable();
            $table->string('color', 120)->nullable();
            $table->date('stocked_on');
            $table->string('location', 200)->nullable();
            $table->text('notes')->nullable();
            $table->string('status', 20)->default('in_stock');
            // The day it was sold or taken out of stock.
            $table->date('status_changed_on')->nullable();
            $table->foreignId('sold_preform_id')->nullable()->constrained('preforms')->restrictOnDelete();
            $table->text('status_note')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index('status');
            $table->index('furniture_model_id');
            $table->index('sold_preform_id');
        });

        Schema::create('maintenance_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            // The original sale, when there is one (always the customer's own).
            $table->foreignId('preform_id')->nullable()->constrained()->restrictOnDelete();
            $table->date('requested_on');
            // The day the team goes to the customer (the paper form's receipt date).
            $table->date('visit_on')->nullable();
            $table->text('details');
            // Free text: the maintenance team aren't users of the system.
            $table->string('handled_by', 120)->nullable();
            $table->string('status', 20)->default('open');
            $table->date('completed_on')->nullable();
            $table->text('resolution_note')->nullable();
            $table->text('cancel_reason')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['status', 'requested_on']);
            $table->index('customer_id');
            $table->index('preform_id');
        });

        $this->updateWarehouseAccess();
    }

    public function down(): void
    {
        Schema::dropIfExists('maintenance_requests');
        Schema::dropIfExists('stock_items');

        Schema::table('preforms', function (Blueprint $table) {
            $table->dropIndex(['status', 'warehouse_received_on']);
            $table->dropConstrainedForeignId('warehouse_received_by');
            $table->dropColumn(['warehouse_received_on', 'warehouse_note']);
        });
    }

    /**
     * Who may use the warehouse. The permissions already exist, so the seeder
     * (which only hands out newly introduced ones) would never give them to
     * roles created earlier: sales may now record receipts and stock, and
     * accounting and the factory may look. Fresh installs get the same from
     * RoleName::defaultPermissions(); nothing else in the matrix is touched.
     */
    private function updateWarehouseAccess(): void
    {
        $grants = [
            'sales' => ['warehouse.view', 'warehouse.create', 'warehouse.update'],
            'accounting' => ['warehouse.view'],
            'factory' => ['warehouse.view'],
        ];

        foreach ($grants as $roleName => $permissions) {
            $role = Role::query()->where('name', $roleName)->where('guard_name', 'web')->first();

            if ($role === null) {
                continue;
            }

            foreach ($permissions as $name) {
                $permission = Permission::query()->where('name', $name)->where('guard_name', 'web')->first();

                if ($permission !== null) {
                    $role->givePermissionTo($permission);
                }
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
