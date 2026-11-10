<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Customer accounts: instalments, refunds, transfers between preforms,
     * voided payments and receipt numbers. Payments stay undeletable: a mistake
     * is voided (it stays visible and no longer counts).
     */
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            // A transfer between preforms moves money already received: no method.
            $table->string('method', 20)->nullable()->change();
            $table->timestamp('voided_at')->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->text('void_reason')->nullable();
            // The other half of a transfer (out of one preform, into another).
            $table->foreignId('related_payment_id')->nullable()->constrained('payments')->restrictOnDelete();
            $table->unsignedBigInteger('receipt_number')->nullable()->unique();
        });

        // A voided first payment can be entered again from the preform form.
        DB::statement('DROP INDEX IF EXISTS payments_one_first_payment_per_preform');
        DB::statement("CREATE UNIQUE INDEX payments_one_first_payment_per_preform ON payments (preform_id) WHERE kind = 'first_payment' AND voided_at IS NULL");

        $this->numberExistingReceipts();
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS payments_one_first_payment_per_preform');

        Schema::table('payments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('related_payment_id');
            $table->dropConstrainedForeignId('voided_by');
            $table->dropColumn(['voided_at', 'void_reason', 'receipt_number']);
        });

        DB::statement("CREATE UNIQUE INDEX payments_one_first_payment_per_preform ON payments (preform_id) WHERE kind = 'first_payment'");
        DB::table('document_counters')->where('key', 'receipts')->delete();
    }

    /**
     * Payments taken so far get receipt numbers in the order they were paid.
     */
    private function numberExistingReceipts(): void
    {
        $number = 0;

        DB::table('payments')
            ->where('amount', '>', 0)
            ->orderBy('paid_on')
            ->orderBy('id')
            ->pluck('id')
            ->each(function (int $id) use (&$number): void {
                DB::table('payments')->where('id', $id)->update(['receipt_number' => ++$number]);
            });

        if ($number > 0) {
            DB::table('document_counters')->updateOrInsert(['key' => 'receipts'], ['last_number' => $number]);
        }
    }
};
