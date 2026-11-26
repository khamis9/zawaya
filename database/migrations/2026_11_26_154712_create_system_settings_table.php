<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Administration › Settings: one row holding the business details printed on
     * documents and the system-wide defaults. Document numbers stay in
     * document_counters.
     */
    public function up(): void
    {
        Schema::create('system_settings', function (Blueprint $table) {
            $table->id();
            $table->string('shop_name_ar', 100)->nullable();
            $table->string('shop_name_en', 100)->nullable();
            // Up to three, stored like every phone number (Phone::normalize).
            $table->jsonb('phones')->default('[]');
            $table->string('address_ar', 160)->nullable();
            $table->string('address_en', 160)->nullable();
            $table->string('footer_note', 200)->nullable();
            $table->string('default_print_language', 2)->default('ar');
            // Days after the order date a new preform's delivery date is
            // prefilled with; 0 for none.
            $table->unsignedSmallInteger('default_delivery_lead_days')->default(0);
            $table->timestamps();
        });

        DB::table('system_settings')->insert(['id' => 1, 'created_at' => now(), 'updated_at' => now()]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('system_settings');
    }
};
