<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The warehouse works per order. Every production order and every supplier
     * order gets a warehouse state (waiting, arrived, delivered, delivered
     * directly); a preform is "ready for delivery" when all its orders are in.
     * The old per-preform stamp (preforms.warehouse_*) is backfilled into the
     * orders and then left alone: nothing reads or writes it any more, and a
     * later cleanup drops it.
     *
     * Ready stock becomes "Add goods": a kind (showroom stock or customer
     * goods), a customer and an optional preform, a category, structured pieces
     * instead of free text, photos, and an optional sale and cost price.
     */
    public function up(): void
    {
        Schema::table('production_orders', function (Blueprint $table) {
            $table->string('warehouse_state', 24)->default('waiting');
            $table->date('warehouse_arrived_on')->nullable();
            $table->foreignId('warehouse_arrived_by')->nullable()->constrained('users')->nullOnDelete();
            $table->date('warehouse_delivered_on')->nullable();
            $table->foreignId('warehouse_delivered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('warehouse_note')->nullable();

            $table->index('warehouse_state');
        });

        Schema::table('supplier_orders', function (Blueprint $table) {
            // The arrival date is received_on, the person received_by.
            $table->string('warehouse_state', 24)->default('waiting');
            $table->foreignId('received_by')->nullable()->constrained('users')->nullOnDelete();
            $table->date('warehouse_delivered_on')->nullable();
            $table->foreignId('warehouse_delivered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('warehouse_note')->nullable();

            $table->index('warehouse_state');
        });

        $this->backfillOrders();

        Schema::table('stock_items', function (Blueprint $table) {
            $table->string('kind', 20)->default('showroom_stock');
            $table->foreignId('customer_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('preform_id')->nullable()->constrained()->restrictOnDelete();
            $table->text('reason')->nullable();
            $table->string('category', 100)->nullable();
            $table->decimal('sale_price', 12, 2)->nullable();
            $table->decimal('cost_price', 12, 2)->nullable();

            $table->index(['kind', 'status']);
        });

        Schema::create('stock_item_pieces', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stock_item_id')->constrained()->cascadeOnDelete();
            $table->foreignId('furniture_model_piece_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name', 200);
            $table->string('size_type', 100)->nullable();
            $table->string('side', 10)->nullable();
            $table->unsignedInteger('quantity')->default(1);
            $table->unsignedSmallInteger('length_cm')->nullable();
            $table->unsignedSmallInteger('depth_cm')->nullable();
            $table->unsignedInteger('position')->default(0);
        });

        // What was typed as free text becomes one named piece, so nothing is lost.
        DB::table('stock_items')
            ->whereNotNull('contents')
            ->where('contents', '!=', '')
            ->orderBy('id')
            ->each(function (object $item): void {
                DB::table('stock_item_pieces')->insert([
                    'stock_item_id' => $item->id,
                    'name' => mb_substr((string) $item->contents, 0, 200),
                    'quantity' => 1,
                    'position' => 0,
                ]);
            });

        Schema::table('stock_items', function (Blueprint $table) {
            $table->dropColumn('contents');
        });

        // Stock keeps several photos now, in the `images` collection.
        DB::table('media')
            ->where('model_type', 'App\\Models\\StockItem')
            ->where('collection_name', 'photo')
            ->update(['collection_name' => 'images']);
    }

    public function down(): void
    {
        DB::table('media')
            ->where('model_type', 'App\\Models\\StockItem')
            ->where('collection_name', 'images')
            ->update(['collection_name' => 'photo']);

        Schema::table('stock_items', function (Blueprint $table) {
            $table->string('contents', 500)->nullable();
        });

        DB::table('stock_item_pieces')->orderBy('stock_item_id')->orderBy('position')->get()->groupBy('stock_item_id')
            ->each(function ($pieces, $stockItemId): void {
                DB::table('stock_items')->where('id', $stockItemId)->update([
                    'contents' => mb_substr($pieces->map(fn (object $piece): string => $piece->quantity.' x '.$piece->name)->implode(', '), 0, 500),
                ]);
            });

        Schema::dropIfExists('stock_item_pieces');

        Schema::table('stock_items', function (Blueprint $table) {
            $table->dropIndex(['kind', 'status']);
            $table->dropConstrainedForeignId('customer_id');
            $table->dropConstrainedForeignId('preform_id');
            $table->dropColumn(['kind', 'reason', 'category', 'sale_price', 'cost_price']);
        });

        Schema::table('supplier_orders', function (Blueprint $table) {
            $table->dropIndex(['warehouse_state']);
            $table->dropConstrainedForeignId('received_by');
            $table->dropConstrainedForeignId('warehouse_delivered_by');
            $table->dropColumn(['warehouse_state', 'warehouse_delivered_on', 'warehouse_note']);
        });

        Schema::table('production_orders', function (Blueprint $table) {
            $table->dropIndex(['warehouse_state']);
            $table->dropConstrainedForeignId('warehouse_arrived_by');
            $table->dropConstrainedForeignId('warehouse_delivered_by');
            $table->dropColumn(['warehouse_state', 'warehouse_arrived_on', 'warehouse_delivered_on', 'warehouse_note']);
        });
    }

    /**
     * Preforms that had their goods stamped as received keep them in the
     * warehouse: their sent, live production orders are arrived on that date
     * by that user. Orders of a preform that was delivered since count as
     * delivered, dated by its last move to archived. Supplier orders already
     * received are arrived (delivered when the preform was).
     */
    private function backfillOrders(): void
    {
        DB::table('supplier_orders')
            ->where('status', 'received')
            ->update(['warehouse_state' => 'arrived']);

        DB::table('preforms')
            ->whereNotNull('warehouse_received_on')
            ->orderBy('id')
            ->each(function (object $preform): void {
                DB::table('production_orders')
                    ->where('preform_id', $preform->id)
                    ->whereNotNull('sent_at')
                    ->whereNull('cancelled_at')
                    ->whereNull('deleted_at')
                    ->update([
                        'warehouse_state' => 'arrived',
                        'warehouse_arrived_on' => $preform->warehouse_received_on,
                        'warehouse_arrived_by' => $preform->warehouse_received_by,
                        'warehouse_note' => $preform->warehouse_note,
                    ]);
            });

        DB::table('preforms')
            ->where('status', 'archived')
            ->orderBy('id')
            ->each(function (object $preform): void {
                $deliveredAt = DB::table('activity_log')
                    ->where('subject_type', 'App\\Models\\Preform')
                    ->where('subject_id', $preform->id)
                    ->where('event', 'status_changed')
                    ->where('attribute_changes->attributes->preform_status', 'archived')
                    ->orderByDesc('id')
                    ->value('created_at');
                $deliveredOn = substr((string) ($deliveredAt ?? $preform->updated_at), 0, 10);

                foreach (['production_orders', 'supplier_orders'] as $table) {
                    DB::table($table)
                        ->where('preform_id', $preform->id)
                        ->where('warehouse_state', 'arrived')
                        ->update(['warehouse_state' => 'delivered', 'warehouse_delivered_on' => $deliveredOn]);
                }
            });
    }
};
