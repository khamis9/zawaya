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
        // Gapless document numbers: a counter row updated inside the saving
        // transaction, so a rollback gives the number back (a sequence would not).
        Schema::create('document_counters', function (Blueprint $table) {
            $table->string('key', 40)->primary();
            $table->unsignedBigInteger('last_number')->default(0);
        });

        Schema::create('preforms', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('number')->unique();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->foreignId('seller_id')->constrained('users')->restrictOnDelete();
            $table->string('status', 20)->default('active');
            $table->date('order_date');
            $table->date('delivery_date');
            $table->text('notes')->nullable();
            // Always calculated on the server.
            $table->decimal('subtotal', 12, 2);
            $table->string('discount_type', 20)->nullable();
            // What was typed: dollars or a percentage.
            $table->decimal('discount_value', 12, 2)->nullable();
            // What it came to, in dollars.
            $table->decimal('discount_amount', 12, 2)->default(0);
            $table->decimal('total', 12, 2);
            $table->foreignId('created_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index('status');
            $table->index('customer_id');
            $table->index('seller_id');
            $table->index('delivery_date');
        });

        Schema::create('preform_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('preform_id')->constrained()->cascadeOnDelete();
            // Null for a custom line.
            $table->foreignId('furniture_model_id')->nullable()->constrained()->restrictOnDelete();
            // Snapshots, so catalog changes never alter an existing preform.
            $table->string('item_name', 200);
            $table->string('category', 30)->nullable();
            // "set" or "pieces"; null for a custom line.
            $table->string('sale_unit', 20)->nullable();
            $table->string('color', 120)->nullable();
            $table->text('notes')->nullable();
            $table->unsignedSmallInteger('quantity')->default(1);
            // Null when sold by pieces: each piece has its own price.
            $table->decimal('unit_price', 12, 2)->nullable();
            $table->decimal('line_total', 12, 2);
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();

            $table->index('preform_id');
            $table->index('furniture_model_id');
        });

        Schema::create('preform_line_pieces', function (Blueprint $table) {
            $table->id();
            $table->foreignId('preform_line_id')->constrained()->cascadeOnDelete();
            $table->foreignId('furniture_model_piece_id')->nullable()->constrained()->nullOnDelete();
            $table->string('piece_name', 120);
            $table->string('size_type', 20)->nullable();
            $table->unsignedSmallInteger('quantity');
            $table->decimal('unit_price', 12, 2);
            $table->decimal('line_total', 12, 2);

            $table->index('preform_line_id');
        });

        // Never hard-deleted: restrictive keys and no delete route.
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('preform_id')->constrained()->restrictOnDelete();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->string('kind', 20);
            $table->decimal('amount', 12, 2);
            $table->string('method', 20);
            $table->date('paid_on');
            $table->foreignId('received_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->text('note')->nullable();
            $table->timestamps();

            $table->index('preform_id');
            $table->index('customer_id');
        });

        DB::statement("CREATE UNIQUE INDEX payments_one_first_payment_per_preform ON payments (preform_id) WHERE kind = 'first_payment'");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('payments');
        Schema::dropIfExists('preform_line_pieces');
        Schema::dropIfExists('preform_lines');
        Schema::dropIfExists('preforms');
        Schema::dropIfExists('document_counters');
    }
};
