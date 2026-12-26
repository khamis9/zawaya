<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The preform line's notes, for the factory. Older orders stay empty on
     * purpose: their notes were written as private.
     */
    public function up(): void
    {
        Schema::table('production_orders', function (Blueprint $table) {
            $table->text('remarks')->nullable()->after('details');
        });
    }

    public function down(): void
    {
        Schema::table('production_orders', function (Blueprint $table) {
            $table->dropColumn('remarks');
        });
    }
};
