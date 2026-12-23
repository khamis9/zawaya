<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * How many of the item stand on the floor (the price is per unit, and the
     * item's pieces describe one unit). Existing items are one each.
     */
    public function up(): void
    {
        Schema::table('showroom_display_items', function (Blueprint $table) {
            $table->unsignedInteger('quantity')->default(1)->after('sale_unit');
        });
    }

    public function down(): void
    {
        Schema::table('showroom_display_items', function (Blueprint $table) {
            $table->dropColumn('quantity');
        });
    }
};
