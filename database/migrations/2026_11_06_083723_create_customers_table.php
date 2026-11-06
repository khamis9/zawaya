<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->string('name', 160);
            // Lowercased, Arabic-letter-folded name used for search.
            $table->string('search_name', 160);
            // Normalized: Lebanese numbers as 8 national digits, foreign ones as "+<digits>".
            $table->string('phone', 20);
            $table->string('phone_secondary', 20)->nullable();
            $table->foreignId('area_id')->constrained()->restrictOnDelete();
            $table->string('address', 500)->nullable();
            $table->string('floor', 40)->nullable();
            $table->string('type', 20)->default('retail');
            $table->string('company_name', 160)->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index('phone');
            $table->index('phone_secondary');
            $table->index('type');
            $table->index('created_at');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('CREATE EXTENSION IF NOT EXISTS pg_trgm');
            DB::statement('CREATE INDEX customers_search_name_trgm ON customers USING gin (search_name gin_trgm_ops)');
            DB::statement('CREATE INDEX customers_phone_trgm ON customers USING gin (phone gin_trgm_ops)');
            DB::statement('CREATE INDEX customers_phone_secondary_trgm ON customers USING gin (phone_secondary gin_trgm_ops)');
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('customers');
    }
};
