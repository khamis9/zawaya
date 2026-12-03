<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Things bought from suppliers (a supplier's own catalog): name, photos and
     * the prices we pay and sell them for.
     */
    public function up(): void
    {
        Schema::create('supplier_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('supplier_id')->constrained()->restrictOnDelete();
            $table->string('name', 200);
            $table->string('search_name', 250)->default('');
            $table->string('category', 100)->nullable();
            $table->text('description')->nullable();
            $table->decimal('buy_price', 12, 2)->nullable();
            $table->decimal('wholesale_price', 12, 2)->nullable();
            $table->decimal('retail_price', 12, 2)->nullable();
            $table->timestamp('archived_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['supplier_id', 'archived_at']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('CREATE INDEX supplier_items_search_name_trgm ON supplier_items USING gin (search_name gin_trgm_ops)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('supplier_items');
    }
};
