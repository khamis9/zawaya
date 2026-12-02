<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('preform_lines', function (Blueprint $table) {
            // The line's own notes, apart from its details (the `notes` column).
            $table->text('remarks')->nullable()->after('notes');
        });

        Schema::table('preforms', function (Blueprint $table) {
            $table->date('next_payment_on')->nullable()->after('delivery_note');
            $table->index('next_payment_on');
        });
    }

    public function down(): void
    {
        Schema::table('preforms', function (Blueprint $table) {
            $table->dropIndex(['next_payment_on']);
            $table->dropColumn('next_payment_on');
        });

        Schema::table('preform_lines', function (Blueprint $table) {
            $table->dropColumn('remarks');
        });
    }
};
