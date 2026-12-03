<?php

use App\Actions\SupplierOrders\ChangeSupplierOrderStatus;
use App\Actions\SupplierOrders\SaveSupplierOrder;
use App\Enums\Locale;
use App\Enums\RoleName;
use App\Enums\WarehouseState;
use App\Models\Preform;
use App\Models\PreformLine;
use App\Models\Supplier;
use App\Models\SupplierOrder;
use App\Models\SystemSetting;
use App\Models\User;
use App\Support\LineDestinations;
use Database\Seeders\RolesAndPermissionsSeeder;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->travelTo('2026-11-10 09:00:00');
    SystemSetting::current()->update(['default_print_language' => Locale::En]);
    $this->accounting = User::factory()->withRole(RoleName::Accounting)->create();
    $this->preform = Preform::factory()->create();
    $this->line = $this->preform->lines()->create([
        'item_name' => 'Table',
        'source' => 'mixed',
        'quantity' => 1,
        'unit_price' => '500',
        'line_total' => '500',
    ]);
});

function destinationOrder(object $test, string $supplier): SupplierOrder
{
    return SaveSupplierOrder::handle(null, [
        'supplier_id' => Supplier::factory()->create(['name' => $supplier])->id,
        'customer_id' => null,
        'preform_id' => $test->preform->id,
        'ordered_on' => '2026-11-09',
        'expected_on' => null,
        'voucher_number' => null,
        'notes' => null,
    ], [['id' => null, 'preform_line_id' => $test->line->id, 'description' => 'Table top', 'quantity' => 1, 'unit_price' => null]], $test->accounting);
}

/**
 * @return list<string>
 */
function destinationStates(PreformLine $line): array
{
    return array_map(
        fn (array $destination): string => ($destination['supplier'] ?? $destination['kind']).': '.$destination['state'],
        LineDestinations::of($line->fresh()->load(['productionOrders', 'supplierOrderLines.order.supplier'])),
    );
}

test('a line says what is still to be ordered, and how far each order has got', function () {
    expect(destinationStates($this->line))->toBe(['factory: missing', 'supplier: missing']);

    $this->actingAs(User::factory()->withRole(RoleName::Sales)->create())
        ->post(route('production-orders.generate', $this->preform));
    $first = destinationOrder($this, 'Sofa Co');
    $second = destinationOrder($this, 'Brass Co');
    $cancelled = destinationOrder($this, 'Gone Co');
    ChangeSupplierOrderStatus::cancel($cancelled, 'No stock', $this->accounting);

    expect(destinationStates($this->line))->toBe(['factory: draft', 'Sofa Co: not_sent', 'Brass Co: not_sent']);

    $this->line->productionOrders()->sole()->forceFill(['sent_at' => now()])->save();
    ChangeSupplierOrderStatus::markSent($first, $this->accounting);
    ChangeSupplierOrderStatus::receive($second, '2026-11-10');

    expect(destinationStates($this->line))->toBe(['factory: sent', 'Sofa Co: sent', 'Brass Co: arrived']);

    $first->fresh()->forceFill(['warehouse_state' => WarehouseState::Delivered])->save();

    expect(destinationStates($this->line))->toBe(['factory: sent', 'Sofa Co: delivered', 'Brass Co: arrived']);
});

test('the showroom orders log shows where each line went, on screen and on paper', function () {
    $order = destinationOrder($this, 'Sofa Co');
    ChangeSupplierOrderStatus::markSent($order, $this->accounting);
    $sales = User::factory()->withRole(RoleName::Sales)->create();

    $this->actingAs($sales)
        ->get(route('showroom-orders.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('orders.data.0.destinations.0.0.kind', 'factory')
            ->where('orders.data.0.destinations.0.1.supplier', 'Sofa Co')
            ->where('orders.data.0.destinations.0.1.state', 'sent')
            ->where('orders.data.0.destinations.0.1.sent_on', '2026-11-10'));

    $this->actingAs($sales)
        ->get(route('print.showroom-orders-log', ['lang' => 'en']))
        ->assertOk()
        ->assertSee('Factory: No order yet')
        ->assertSee('Sofa Co: Sent');
});
