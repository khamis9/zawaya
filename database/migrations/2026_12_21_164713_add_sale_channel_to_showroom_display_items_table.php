<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * How a sold display item was sold: retail or wholesale. Null while it is
     * not sold (and for items sold before this was recorded).
     */
    public function up(): void
    {
        Schema::table('showroom_display_items', function (Blueprint $table) {
            $table->string('sale_channel', 12)->nullable()->after('sold_preform_id');
        });
    }

    public function down(): void
    {
        Schema::table('showroom_display_items', function (Blueprint $table) {
            $table->dropColumn('sale_channel');
        });
    }
};
