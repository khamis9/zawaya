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
        Schema::create('suppliers', function (Blueprint $table) {
            $table->id();
            $table->string('name', 160);
            // Lowercased, Arabic-letter-folded name + contact person, used for search.
            $table->string('search_name', 340);
            $table->string('contact_person', 160)->nullable();
            // Normalized: Lebanese numbers as 8 national digits, foreign ones as "+<digits>".
            $table->string('phone', 20);
            $table->string('phone_secondary', 20)->nullable();
            $table->foreignId('area_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('address', 500)->nullable();
            $table->jsonb('categories')->default('[]');
            $table->string('categories_note', 255)->nullable();
            $table->text('notes')->nullable();
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index('phone');
            $table->index('phone_secondary');
            $table->index('is_active');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('CREATE EXTENSION IF NOT EXISTS pg_trgm');
            DB::statement('CREATE INDEX suppliers_search_name_trgm ON suppliers USING gin (search_name gin_trgm_ops)');
            DB::statement('CREATE INDEX suppliers_phone_trgm ON suppliers USING gin (phone gin_trgm_ops)');
            DB::statement('CREATE INDEX suppliers_categories_gin ON suppliers USING gin (categories)');
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('suppliers');
    }
};
