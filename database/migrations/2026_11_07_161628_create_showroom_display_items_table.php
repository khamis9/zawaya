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
        Schema::create('showroom_display_items', function (Blueprint $table) {
            $table->id();
            // A model with display items (even archived ones) can't be deleted permanently.
            $table->foreignId('furniture_model_id')->constrained()->restrictOnDelete();
            // "set" (the full set) or "pieces" (see showroom_display_item_pieces).
            $table->string('sale_unit', 20);
            $table->string('color', 120)->nullable();
            $table->decimal('price', 12, 2);
            $table->date('displayed_on');
            $table->string('status', 20)->default('on_display');
            // The day it was sold or removed.
            $table->date('status_changed_on')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index('status');
            $table->index('furniture_model_id');
        });

        Schema::create('showroom_display_item_pieces', function (Blueprint $table) {
            $table->id();
            $table->foreignId('showroom_display_item_id')->constrained()->cascadeOnDelete();
            // Kept as a snapshot if the model's piece is later removed.
            $table->foreignId('furniture_model_piece_id')->nullable()->constrained()->nullOnDelete();
            $table->string('piece_name', 120);
            $table->unsignedSmallInteger('quantity');

            $table->index('showroom_display_item_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('showroom_display_item_pieces');
        Schema::dropIfExists('showroom_display_items');
    }
};
