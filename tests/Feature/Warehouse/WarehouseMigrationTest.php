<?php

use App\Enums\WarehouseState;
use App\Models\Preform;
use App\Models\ProductionOrder;
use App\Models\StockItem;
use App\Models\SupplierOrder;
use App\Models\User;
use App\Support\WarehouseOrderLog;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Rolls the per-order warehouse migration back and runs it again over data in
 * the old shape, to prove nothing already in the warehouse is lost. Postgres
 * runs schema changes inside the test's transaction, so all of it is undone.
 */
function warehouseMigration(): Migration
{
    return require database_path('migrations/2026_12_03_100000_warehouse_states_and_customer_goods.php');
}

test('backfill keeps preforms that were stamped as received in the warehouse', function () {
    $receiver = User::factory()->create();

    $stamped = Preform::factory()->create([
        'order_date' => '2026-11-01',
        'warehouse_received_on' => '2026-11-05',
        'warehouse_note' => 'Shelf 2',
        'warehouse_received_by' => $receiver->id,
    ]);
    $sent = ProductionOrder::factory()->sent()->create(['preform_id' => $stamped->id]);
    $cancelled = ProductionOrder::factory()->sent()->cancelled()->create(['preform_id' => $stamped->id]);
    $draft = ProductionOrder::factory()->create(['preform_id' => $stamped->id]);
    $supplier = SupplierOrder::factory()->received('2026-11-04')->create(['preform_id' => $stamped->id]);

    $notStamped = Preform::factory()->create(['order_date' => '2026-11-01']);
    $waiting = ProductionOrder::factory()->sent()->create(['preform_id' => $notStamped->id]);

    $archived = Preform::factory()->archived()->create(['order_date' => '2026-11-01', 'warehouse_received_on' => '2026-11-03']);
    $delivered = ProductionOrder::factory()->sent()->create(['preform_id' => $archived->id]);

    $stock = StockItem::factory()->create();

    $migration = warehouseMigration();
    $migration->down();

    DB::table('stock_items')->where('id', $stock->id)->update(['contents' => '3-seater, pouf']);

    $migration->up();

    // The stamp's orders are in the warehouse on that date, by that user.
    expect(ProductionOrder::find($sent->id)->warehouse_state)->toBe(WarehouseState::Arrived)
        ->and(ProductionOrder::find($sent->id)->warehouse_arrived_on->toDateString())->toBe('2026-11-05')
        ->and(ProductionOrder::find($sent->id)->warehouse_arrived_by)->toBe($receiver->id)
        ->and(ProductionOrder::find($sent->id)->warehouse_note)->toBe('Shelf 2')
        // A cancelled order, a draft and an order of an unstamped preform stay waiting.
        ->and(ProductionOrder::find($cancelled->id)->warehouse_state)->toBe(WarehouseState::Waiting)
        ->and(ProductionOrder::find($draft->id)->warehouse_state)->toBe(WarehouseState::Waiting)
        ->and(ProductionOrder::find($waiting->id)->warehouse_state)->toBe(WarehouseState::Waiting)
        // A received supplier order is arrived.
        ->and(SupplierOrder::find($supplier->id)->warehouse_state)->toBe(WarehouseState::Arrived)
        // A preform delivered since has its goods marked delivered, not stuck in the warehouse.
        ->and(ProductionOrder::find($delivered->id)->warehouse_state)->toBe(WarehouseState::Delivered)
        ->and(ProductionOrder::find($delivered->id)->warehouse_delivered_on)->not->toBeNull();

    // The old columns are still there, untouched.
    expect(Preform::find($stamped->id)->getRawOriginal('warehouse_received_on'))->toStartWith('2026-11-05');

    // The warehouse list still shows the stamped preform's order.
    expect(WarehouseOrderLog::inWarehouseCount())->toBe(2);

    // Free-text contents became one named piece.
    $piece = StockItem::find($stock->id)->pieces->sole();

    expect($piece->name)->toBe('3-seater, pouf')->and($piece->quantity)->toBe(1);
});

test('down puts the pieces back as text', function () {
    $stock = StockItem::factory()->create();
    $stock->pieces()->create(['name' => 'Sofa', 'quantity' => 2, 'position' => 0]);
    $stock->pieces()->create(['name' => 'Pouf', 'quantity' => 1, 'position' => 1]);

    warehouseMigration()->down();

    expect(DB::table('stock_items')->where('id', $stock->id)->value('contents'))->toBe('2 x Sofa, 1 x Pouf');
});
