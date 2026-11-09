<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('production_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('preform_id')->constrained()->restrictOnDelete();
            // Null for orders added by hand, and when the line is later removed.
            $table->foreignId('preform_line_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 20);
            $table->string('model_name', 200);
            $table->string('color', 120)->nullable();
            $table->text('details')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->foreignId('sent_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('updated_after_sending_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index('preform_id');
            $table->index('preform_line_id');
            $table->index('sent_at');
        });

        // A size row (living room), a piece box (bedroom) or a generic piece.
        Schema::create('production_order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('production_order_id')->constrained()->cascadeOnDelete();
            // Null on living-room rows, which are named by their size.
            $table->string('name', 120)->nullable();
            $table->string('size_type', 20)->nullable();
            $table->unsignedSmallInteger('quantity')->default(1);
            $table->text('notes')->nullable();
            $table->unsignedSmallInteger('position')->default(0);

            $table->index('production_order_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('production_order_items');
        Schema::dropIfExists('production_orders');
    }
};
