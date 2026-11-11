<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Supplier orders (طلبيات الموردين), their lines, and the payments made to
     * suppliers. Money is decimal(12,2) USD. Nothing here is hard-deleted: orders
     * are cancelled or soft-deleted, payments are voided.
     */
    public function up(): void
    {
        Schema::create('supplier_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('supplier_id')->constrained()->restrictOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('preform_id')->nullable()->constrained()->restrictOnDelete();
            $table->date('ordered_on');
            $table->date('expected_on')->nullable();
            $table->string('voucher_number', 60)->nullable();
            $table->text('notes')->nullable();
            $table->decimal('total', 12, 2)->default(0);
            $table->string('status', 20)->default('ordered');
            $table->date('received_on')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->text('cancel_reason')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['supplier_id', 'status']);
            $table->index('ordered_on');
            $table->index('preform_id');
        });

        Schema::create('supplier_order_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('supplier_order_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('position')->default(0);
            $table->string('description', 300);
            $table->unsignedInteger('quantity')->default(1);
            $table->decimal('unit_price', 12, 2)->default(0);
            $table->decimal('line_total', 12, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('supplier_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('supplier_id')->constrained()->restrictOnDelete();
            $table->decimal('amount', 12, 2);
            $table->string('method', 20);
            $table->string('method_note', 200)->nullable();
            $table->date('paid_on');
            $table->text('note')->nullable();
            $table->boolean('is_advance')->default(false);
            $table->foreignId('paid_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('voided_at')->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->text('void_reason')->nullable();
            $table->timestamps();

            $table->index(['supplier_id', 'paid_on']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('CREATE INDEX supplier_orders_voucher_trgm ON supplier_orders USING gin (voucher_number gin_trgm_ops)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('supplier_payments');
        Schema::dropIfExists('supplier_order_lines');
        Schema::dropIfExists('supplier_orders');
    }
};
