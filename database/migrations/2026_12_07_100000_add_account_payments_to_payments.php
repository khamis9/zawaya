<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Pay on account: one amount spread over a customer's preforms. Its rows
     * share a group id, and each keeps the receipt's figures as they were.
     */
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->uuid('account_payment_id')->nullable()->index();
            $table->jsonb('account_receipt')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropIndex(['account_payment_id']);
            $table->dropColumn(['account_payment_id', 'account_receipt']);
        });
    }
};
