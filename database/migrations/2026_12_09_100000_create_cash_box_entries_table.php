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
        Schema::create('cash_box_entries', function (Blueprint $table) {
            $table->id();
            $table->string('type', 30);
            // in | out. Fixed by the type, except for an adjustment.
            $table->string('direction', 3);
            $table->string('method', 10);
            $table->decimal('amount', 12, 2);
            $table->date('entry_date');
            $table->string('category', 120)->nullable();
            $table->foreignId('employee_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('advance_id')->nullable()->constrained('cash_box_entries')->restrictOnDelete();
            $table->string('paid_to', 160)->nullable();
            $table->text('note')->nullable();
            $table->unsignedBigInteger('voucher_number')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('voided_at')->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('void_reason')->nullable();
            $table->timestamps();

            $table->index(['entry_date', 'id']);
            $table->index('employee_id');
            $table->index('advance_id');
        });

        // Payment vouchers (سند صرف) for money paid out, numbered when first printed.
        Schema::table('payments', function (Blueprint $table) {
            $table->unsignedBigInteger('voucher_number')->nullable();
        });
        Schema::table('supplier_payments', function (Blueprint $table) {
            $table->unsignedBigInteger('voucher_number')->nullable();
        });

        $permissions = collect(['cash_box.view', 'cash_box.manage'])
            ->map(fn (string $name) => Permission::findOrCreate($name, 'web'));

        foreach (['admin', 'accounting'] as $name) {
            Role::query()->where('name', $name)->where('guard_name', 'web')->first()?->givePermissionTo($permissions);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::table('supplier_payments', fn (Blueprint $table) => $table->dropColumn('voucher_number'));
        Schema::table('payments', fn (Blueprint $table) => $table->dropColumn('voucher_number'));
        Schema::dropIfExists('cash_box_entries');
    }
};
