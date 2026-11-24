<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The weekly plan: a snapshot of the coming week (Monday to Sunday), taken on
     * Sunday night, so it doesn't change under people's feet during the week.
     * `data` holds raw values only (ids, names, ISO dates, enum values, amounts);
     * each viewer sees it in their language and only the sections they may see.
     */
    public function up(): void
    {
        Schema::create('weekly_plans', function (Blueprint $table) {
            $table->id();
            $table->date('week_start')->unique();
            $table->timestamp('generated_at');
            $table->foreignId('generated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->jsonb('data');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('weekly_plans');
    }
};
