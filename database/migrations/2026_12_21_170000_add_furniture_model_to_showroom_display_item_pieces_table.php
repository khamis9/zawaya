<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A displayed piece keeps the model it belongs to, so one display item can
     * hold pieces from more than one model. Existing pieces take the model of
     * their catalog piece.
     */
    public function up(): void
    {
        Schema::table('showroom_display_item_pieces', function (Blueprint $table) {
            $table->foreignId('furniture_model_id')->nullable()->after('furniture_model_piece_id')->constrained('furniture_models')->nullOnDelete();
        });

        DB::statement('
            UPDATE showroom_display_item_pieces
            SET furniture_model_id = furniture_model_pieces.furniture_model_id
            FROM furniture_model_pieces
            WHERE furniture_model_pieces.id = showroom_display_item_pieces.furniture_model_piece_id
        ');
    }

    public function down(): void
    {
        Schema::table('showroom_display_item_pieces', function (Blueprint $table) {
            $table->dropConstrainedForeignId('furniture_model_id');
        });
    }
};
