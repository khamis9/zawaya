<?php

use App\Support\CatalogLineCost;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    /**
     * Profit: what each preform line costs the business, and who may see it.
     */
    public function up(): void
    {
        Schema::table('preform_lines', function (Blueprint $table) {
            // The factory's own cost of the whole line (never a supplier's).
            $table->decimal('cost_total', 12, 2)->nullable()->after('line_total');
            $table->string('cost_source', 20)->nullable()->after('cost_total');
            $table->boolean('cost_incomplete')->default(false)->after('cost_source');
            // The line as it was when a cost was typed.
            $table->jsonb('cost_baseline')->nullable()->after('cost_incomplete');
            $table->timestamp('cost_entered_at')->nullable()->after('cost_baseline');
            $table->foreignId('cost_entered_by')->nullable()->after('cost_entered_at')->constrained('users')->nullOnDelete();
        });

        CatalogLineCost::backfill();

        $this->giveAdminTheProfits();
    }

    public function down(): void
    {
        Schema::table('preform_lines', function (Blueprint $table) {
            $table->dropConstrainedForeignId('cost_entered_by');
            $table->dropColumn(['cost_total', 'cost_source', 'cost_incomplete', 'cost_baseline', 'cost_entered_at']);
        });
    }

    /**
     * Only the administrator by default; accounting or anyone else gets it
     * from the roles matrix. A fresh install gets it from the seeder.
     */
    private function giveAdminTheProfits(): void
    {
        $role = Role::query()->where('name', 'admin')->where('guard_name', 'web')->first();

        if ($role === null) {
            return;
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $role->givePermissionTo(Permission::findOrCreate('profits.view', 'web'));
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
