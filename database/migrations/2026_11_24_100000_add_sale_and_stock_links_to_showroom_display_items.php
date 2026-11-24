<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A display item that was sold says who bought it (and, when known, on
     * which preform). An item that left the floor ("removed", shown as "moved
     * to warehouse") points at the ready-stock item made for it, and that
     * stock item points back, so either side can find the other.
     */
    public function up(): void
    {
        Schema::table('showroom_display_items', function (Blueprint $table) {
            $table->foreignId('sold_customer_id')->nullable()->constrained('customers')->restrictOnDelete();
            $table->foreignId('sold_preform_id')->nullable()->constrained('preforms')->restrictOnDelete();
            $table->foreignId('stock_item_id')->nullable()->constrained('stock_items')->nullOnDelete();

            $table->index('sold_customer_id');
            $table->index('sold_preform_id');
        });

        Schema::table('stock_items', function (Blueprint $table) {
            $table->foreignId('showroom_display_item_id')->nullable()->constrained('showroom_display_items')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('stock_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('showroom_display_item_id');
        });

        Schema::table('showroom_display_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('stock_item_id');
            $table->dropConstrainedForeignId('sold_preform_id');
            $table->dropConstrainedForeignId('sold_customer_id');
        });
    }
};
