<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Who makes each preform line (existing lines: the factory), which preform
     * line a supplier order line is for, and when an order was sent.
     */
    public function up(): void
    {
        Schema::table('preform_lines', function (Blueprint $table) {
            $table->string('source', 20)->default('factory')->after('sale_unit');
        });

        Schema::table('supplier_order_lines', function (Blueprint $table) {
            $table->foreignId('preform_line_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('supplier_item_id')->nullable()->constrained()->nullOnDelete();
            $table->text('details')->nullable();
            // The buy price may be unknown when ordering: the line then counts $0.
            $table->decimal('unit_price', 12, 2)->nullable()->change();

            $table->index('preform_line_id');
            $table->index('supplier_item_id');
        });

        Schema::table('supplier_orders', function (Blueprint $table) {
            $table->timestamp('sent_at')->nullable();
            $table->foreignId('sent_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('updated_after_sending_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('supplier_orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('sent_by');
            $table->dropColumn(['sent_at', 'updated_after_sending_at']);
        });

        Schema::table('supplier_order_lines', function (Blueprint $table) {
            $table->dropConstrainedForeignId('preform_line_id');
            $table->dropConstrainedForeignId('supplier_item_id');
            $table->dropColumn('details');
        });

        Schema::table('preform_lines', function (Blueprint $table) {
            $table->dropColumn('source');
        });
    }
};
