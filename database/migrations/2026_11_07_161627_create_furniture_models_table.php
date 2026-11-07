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
        Schema::create('furniture_models', function (Blueprint $table) {
            $table->id();
            $table->string('name', 160);
            // Lowercased, Arabic-letter-folded name, used for search.
            $table->string('search_name', 160);
            $table->string('category', 40);
            $table->text('description')->nullable();
            // Full-set prices in USD. The set is offered when it has a retail price.
            $table->decimal('set_retail_price', 12, 2)->nullable();
            $table->decimal('set_wholesale_price', 12, 2)->nullable();
            $table->decimal('set_cost_price', 12, 2)->nullable();
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index('category');
            $table->index('is_active');
        });

        Schema::create('furniture_model_pieces', function (Blueprint $table) {
            $table->id();
            $table->foreignId('furniture_model_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            // Living rooms only: large, medium, small, pouf, chaise_longue.
            $table->string('size_type', 40)->nullable();
            $table->decimal('retail_price', 12, 2)->nullable();
            $table->decimal('wholesale_price', 12, 2)->nullable();
            $table->decimal('cost_price', 12, 2)->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['furniture_model_id', 'sort_order']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('CREATE EXTENSION IF NOT EXISTS pg_trgm');
            DB::statement('CREATE INDEX furniture_models_search_name_trgm ON furniture_models USING gin (search_name gin_trgm_ops)');
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('furniture_model_pieces');
        Schema::dropIfExists('furniture_models');
    }
};
