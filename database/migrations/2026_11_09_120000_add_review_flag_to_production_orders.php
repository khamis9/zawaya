<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('production_orders', function (Blueprint $table) {
            // The line as the order was last checked against it: quantity, how it
            // is sold and its pieces. The banner shows how the line differs now.
            $table->json('review_baseline')->nullable();
            $table->timestamp('review_flagged_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('production_orders', function (Blueprint $table) {
            $table->dropColumn(['review_baseline', 'review_flagged_at']);
        });
    }
};
