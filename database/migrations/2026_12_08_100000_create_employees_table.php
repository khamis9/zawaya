<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employees', function (Blueprint $table) {
            $table->id();
            $table->string('full_name', 160);
            // Lowercased, Arabic-letter-folded name, used for search.
            $table->string('search_name', 200);
            $table->string('father_name', 160)->nullable();
            $table->string('mother_name', 160)->nullable();
            $table->string('phone', 20);
            $table->string('phone_secondary', 20)->nullable();
            $table->string('address', 500)->nullable();
            $table->string('marital_status', 20)->nullable();
            $table->decimal('salary', 12, 2)->nullable();
            $table->string('previous_workplace', 255)->nullable();
            $table->text('notes')->nullable();
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index('phone');
            $table->index('phone_secondary');
            $table->index('is_active');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('CREATE INDEX employees_search_name_trgm ON employees USING gin (search_name gin_trgm_ops)');
            DB::statement('CREATE INDEX employees_phone_trgm ON employees USING gin (phone gin_trgm_ops)');
        }

        $this->grantToAdminAndAccounting();
    }

    public function down(): void
    {
        Schema::dropIfExists('employees');
    }

    /**
     * Admin and accounting get the new permissions once. The seeder only hands
     * out newly introduced permissions to roles created later, so existing
     * roles need this. Later edits in the roles matrix are never overridden.
     */
    private function grantToAdminAndAccounting(): void
    {
        $permissions = collect(['employees.view', 'employees.manage'])
            ->map(fn (string $name) => Permission::findOrCreate($name, 'web'));

        foreach (['admin', 'accounting'] as $name) {
            Role::query()->where('name', $name)->where('guard_name', 'web')->first()?->givePermissionTo($permissions);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
