<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('production_orders', function (Blueprint $table) {
            $table->text('cancel_reason')->nullable();
            // Cancelled by the preform's own cancellation, so restoring it brings the order back.
            $table->boolean('cancelled_with_preform')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('production_orders', function (Blueprint $table) {
            $table->dropColumn(['cancel_reason', 'cancelled_with_preform']);
        });
    }
};
