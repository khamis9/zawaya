<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A display item can be a supplier's item (no model of ours yet): the model
     * becomes optional, and the item points at the supplier item it came from.
     */
    public function up(): void
    {
        Schema::table('showroom_display_items', function (Blueprint $table) {
            $table->foreignId('furniture_model_id')->nullable()->change();
            $table->foreignId('supplier_item_id')->nullable()->after('furniture_model_id')->constrained('supplier_items')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('showroom_display_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('supplier_item_id');
            $table->foreignId('furniture_model_id')->nullable(false)->change();
        });
    }
};
