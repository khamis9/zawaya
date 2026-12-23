<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A free name for a display item that has neither a model of ours nor a
     * supplier's item: stock with no model put in the showroom. The pieces'
     * catalog link (furniture_model_piece_id) is already optional.
     */
    public function up(): void
    {
        Schema::table('showroom_display_items', function (Blueprint $table) {
            $table->string('item_name', 160)->nullable()->after('supplier_item_id');
        });
    }

    public function down(): void
    {
        Schema::table('showroom_display_items', function (Blueprint $table) {
            $table->dropColumn('item_name');
        });
    }
};
