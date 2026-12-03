<?php

use App\Actions\SupplierOrders\SaveSupplierOrder;
use App\Enums\RoleName;
use App\Models\Preform;
use App\Models\ProductionOrder;
use App\Models\Supplier;
use App\Models\SupplierItem;
use App\Models\SupplierOrder;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->travelTo('2026-11-10 09:00:00');
    $this->factory = User::factory()->withRole(RoleName::Factory)->create();
    $seller = User::factory()->withRole(RoleName::Sales)->create();
    $this->supplier = Supplier::factory()->create(['name' => 'Hidden Supplier Co']);
    $this->item = SupplierItem::factory()->create(['supplier_id' => $this->supplier->id, 'name' => 'Hidden catalog item']);
    $this->preform = Preform::factory()->create(['delivery_date' => '2026-11-12']);

    $mixed = $this->preform->lines()->create(['item_name' => 'Table', 'source' => 'mixed', 'quantity' => 1, 'unit_price' => '500', 'line_total' => '500']);
    $this->preform->lines()->create(['item_name' => 'Hidden marble top', 'source' => 'supplier', 'quantity' => 1, 'unit_price' => '500', 'line_total' => '500']);

    $this->actingAs($seller)->post(route('production-orders.generate', $this->preform));
    $this->productionOrder = ProductionOrder::query()->sole();
    $this->actingAs($seller)->post(route('production-orders.send', $this->productionOrder));

    $this->supplierOrder = SaveSupplierOrder::handle(null, [
        'supplier_id' => $this->supplier->id,
        'customer_id' => null,
        'preform_id' => $this->preform->id,
        'ordered_on' => '2026-11-09',
        'expected_on' => null,
        'voucher_number' => null,
        'notes' => null,
    ], [['id' => null, 'preform_line_id' => $mixed->id, 'description' => 'Hidden brass legs', 'quantity' => 4, 'unit_price' => null]], User::factory()->withRole(RoleName::Accounting)->create());
});

test('the factory cannot open supplier orders, suppliers or their items', function (string $method, Closure $url) {
    $this->actingAs($this->factory)->{$method}($url($this))->assertForbidden();
})->with([
    'orders list' => ['get', fn () => route('supplier-orders.index')],
    'an order' => ['get', fn (object $test) => route('supplier-orders.show', $test->supplierOrder)],
    'preform lines' => ['get', fn (object $test) => route('supplier-orders.preform-lines', $test->preform)],
    'mark sent' => ['post', fn (object $test) => route('supplier-orders.sent', $test->supplierOrder)],
    'undo sent' => ['delete', fn (object $test) => route('supplier-orders.sent.undo', $test->supplierOrder)],
    'print' => ['get', fn (object $test) => route('print.supplier-order', $test->supplierOrder)],
    'pdf' => ['get', fn (object $test) => route('print.supplier-order', [$test->supplierOrder, 'format' => 'pdf'])],
    'items' => ['get', fn () => route('supplier-items.index')],
    'item search' => ['get', fn () => route('supplier-items.search')],
    'add item' => ['post', fn () => route('supplier-items.store')],
    'supplier page' => ['get', fn (object $test) => route('suppliers.show', $test->supplier)],
    'preform page' => ['get', fn (object $test) => route('preforms.show', $test->preform)],
    'showroom log' => ['get', fn () => route('showroom-orders.index')],
]);

test('its production orders name no supplier, no source and no supplier-only line', function () {
    // The supplier-only line never became an order.
    expect(ProductionOrder::query()->count())->toBe(1);

    $this->actingAs($this->factory)
        ->get(route('production-orders.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->has('orders.data', 1)
            ->missing('orders.data.0.line_source')
            ->missing('orders.data.0.mixed_line_reminder'))
        ->assertDontSee('Hidden');

    $this->actingAs($this->factory)
        ->get(route('production-orders.show', $this->productionOrder))
        ->assertInertia(fn (Assert $page) => $page
            ->missing('order.line_source')
            ->missing('order.mixed_line_reminder'))
        ->assertDontSee('Hidden');

    $this->actingAs($this->factory)
        ->get(route('print.production-order', $this->productionOrder))
        ->assertOk()
        ->assertDontSee('Hidden')
        ->assertDontSee('ordered from a supplier');
});

test('its weekly plan names no supplier', function () {
    $this->artisan('weekly-plan:generate', ['--week' => '2026-11-09'])->assertSuccessful();

    $this->actingAs($this->factory)
        ->get(route('weekly-plan.index'))
        ->assertOk()
        ->assertDontSee('Hidden');

    $this->actingAs($this->factory)
        ->get(route('print.weekly-plan', '2026-11-09'))
        ->assertOk()
        ->assertDontSee('Hidden');

    expect(SupplierOrder::query()->count())->toBe(1);
});
