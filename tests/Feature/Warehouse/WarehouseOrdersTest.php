<?php

use App\Enums\RoleName;
use App\Enums\WarehouseState;
use App\Models\Preform;
use App\Models\ProductionOrder;
use App\Models\SupplierOrder;
use App\Models\User;
use App\Support\WarehouseOrderLog;
use Database\Seeders\RolesAndPermissionsSeeder;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    // A Tuesday.
    $this->travelTo('2026-11-10 09:00:00');
});

function whUser(RoleName $role = RoleName::Sales): User
{
    return User::factory()->withRole($role)->create();
}

function whPreform(string $delivery = '2026-11-14', array $attributes = []): Preform
{
    return Preform::factory()->create([
        'order_date' => '2026-11-01',
        'delivery_date' => $delivery,
        ...$attributes,
    ]);
}

function whOrder(Preform $preform, string $state = 'waiting', string $on = '2026-11-08'): ProductionOrder
{
    return ProductionOrder::factory()->sent()->create([
        'preform_id' => $preform->id,
        'warehouse_state' => $state,
        'warehouse_arrived_on' => in_array($state, ['arrived', 'delivered'], true) ? $on : null,
        'warehouse_delivered_on' => in_array($state, ['delivered', 'delivered_directly'], true) ? $on : null,
    ]);
}

describe('the warehouse list, one row per order', function () {
    test('shows the orders in the warehouse by default, soonest delivery first, with both kinds of order', function () {
        $later = whPreform('2026-11-20');
        $sooner = whPreform('2026-11-12');
        $production = whOrder($later, 'arrived', '2026-11-09');
        $supplier = SupplierOrder::factory()->received('2026-11-08')->create(['preform_id' => $sooner->id]);
        // Not in the warehouse: waiting, delivered, a draft, a pending-less cancelled preform.
        whOrder(whPreform(), 'waiting');
        whOrder(whPreform(), 'delivered');
        ProductionOrder::factory()->create(['preform_id' => whPreform()->id, 'warehouse_state' => 'arrived']);
        whOrder(Preform::factory()->cancelled()->create(['order_date' => '2026-11-01']), 'arrived');

        $this->actingAs(whUser())
            ->get(route('warehouse.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('warehouse/index')
                ->where('table.filters.stage', 'in_warehouse')
                ->has('orders.data', 2)
                ->where('orders.data.0.kind', 'supplier')
                ->where('orders.data.0.order_id', $supplier->id)
                ->where('orders.data.0.preform_number', $sooner->number)
                ->where('orders.data.0.arrived_on', '2026-11-08')
                ->where('orders.data.1.kind', 'production')
                ->where('orders.data.1.order_id', $production->id)
                ->where('orders.data.1.state', 'arrived')
                ->where('summary.in_warehouse', 2));
    });

    test('an order of a pending preform still shows', function () {
        whOrder(Preform::factory()->pending()->create(['order_date' => '2026-11-01']), 'arrived');

        $this->actingAs(whUser())
            ->get(route('warehouse.index'))
            ->assertInertia(fn (Assert $page) => $page->has('orders.data', 1));
    });

    test('the stage filter: waiting, ready for delivery, delivered and all', function () {
        $ready = whPreform('2026-11-12');
        $partly = whPreform('2026-11-13');
        $waiting = whPreform('2026-11-05');
        $delivered = whPreform('2026-11-16');

        whOrder($ready, 'arrived');
        whOrder($ready, 'delivered_directly');
        whOrder($partly, 'arrived');
        whOrder($partly, 'waiting');
        whOrder($waiting, 'waiting');
        whOrder($delivered, 'delivered');

        $rows = fn (string $stage) => $this->actingAs(whUser())
            ->get(route('warehouse.index', ['filter' => ['stage' => $stage]]))
            ->viewData('page')['props']['orders']['data'];

        expect(collect($rows('waiting'))->pluck('preform_number')->all())->toBe([$waiting->number, $partly->number])
            ->and(collect($rows('waiting'))->first()['overdue'])->toBeTrue();

        // Ready: arrived orders of a preform whose every order is in.
        expect(collect($rows('ready'))->pluck('preform_number')->all())->toBe([$ready->number]);

        // The "Ready for delivery" mark is on the arrived order of the complete preform only.
        $arrived = collect($rows('in_warehouse'));
        expect($arrived->firstWhere('preform_number', $ready->number)['ready'])->toBeTrue()
            ->and($arrived->firstWhere('preform_number', $partly->number)['ready'])->toBeFalse()
            ->and($arrived->firstWhere('preform_number', $partly->number)['progress'])->toBe(['complete' => 1, 'total' => 2]);

        expect(collect($rows('delivered'))->pluck('preform_number')->sort()->values()->all())->toBe(collect([$ready->number, $delivered->number])->sort()->values()->all());
        expect($rows('all'))->toHaveCount(6);
    });

    test('the summary counts orders in the warehouse, waiting and late, and preforms ready', function () {
        $ready = whPreform('2026-11-12');
        whOrder($ready, 'arrived');
        whOrder(whPreform('2026-11-05'), 'waiting');
        whOrder(whPreform('2026-11-20'), 'waiting');

        $this->actingAs(whUser())
            ->get(route('warehouse.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('summary.in_warehouse', 1)
                ->where('summary.ready', 1)
                ->where('summary.count', 2)
                ->where('summary.late', 1));
    });

    test('a typed search is never hidden by the default stage', function () {
        $preform = whPreform('2026-11-12');
        $preform->customer->update(['name' => 'Rima Haddad']);
        whOrder($preform, 'waiting');
        whOrder(whPreform('2026-11-12'), 'arrived');

        $this->actingAs(whUser())
            ->get(route('warehouse.index', ['search' => 'Rima']))
            ->assertInertia(fn (Assert $page) => $page
                ->where('table.filters.stage', 'all')
                ->has('orders.data', 1)
                ->where('orders.data.0.customer_name', 'Rima Haddad'));
    });

    test('filters by delivery dates', function () {
        whOrder(whPreform('2026-11-12'), 'arrived');
        $other = whPreform('2026-11-25');
        whOrder($other, 'arrived');

        $this->actingAs(whUser())
            ->get(route('warehouse.index', ['filter' => ['delivery_from' => '2026-11-20', 'delivery_to' => '2026-11-30']]))
            ->assertInertia(fn (Assert $page) => $page->has('orders.data', 1)->where('orders.data.0.preform_number', $other->number));
    });

    test('the factory never gets supplier orders, prices, payments or phones', function () {
        $preform = whPreform('2026-11-12');
        whOrder($preform, 'arrived');
        SupplierOrder::factory()->received('2026-11-08')->create(['preform_id' => $preform->id]);

        $this->actingAs(whUser(RoleName::Factory))
            ->get(route('warehouse.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('orders.data', 1)
                ->where('orders.data.0.kind', 'production')
                ->where('orders.data.0.preform_id', null)
                ->where('orders.data.0.can_change', false)
                ->where('summary.in_warehouse', 1)
                ->has('orders.data.0', fn (Assert $order) => $order
                    ->hasAll(['key', 'kind', 'order_id', 'label', 'items', 'state', 'arrived_on', 'delivered_on', 'preform_number', 'customer_name', 'area', 'delivery_date', 'ready', 'progress', 'overdue'])
                    ->missingAll(['total', 'subtotal', 'paid', 'remaining', 'phone', 'seller', 'voucher_number'])
                    ->etc()));
    });

    test('a supplier row carries no prices for accounting either', function () {
        $preform = whPreform('2026-11-12');
        SupplierOrder::factory()->received('2026-11-08')->create(['preform_id' => $preform->id, 'total' => '500.00', 'voucher_number' => 'BN-1']);

        $this->actingAs(whUser(RoleName::Accounting))
            ->get(route('warehouse.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('orders.data.0', fn (Assert $order) => $order
                    ->where('kind', 'supplier')
                    ->where('can_change', true)
                    ->missingAll(['total', 'voucher_number', 'phone'])
                    ->etc()));
    });

    test('accounting and the factory can open it; users without warehouse.view can not', function () {
        $this->actingAs(whUser(RoleName::Accounting))->get(route('warehouse.index'))->assertOk();
        $this->actingAs(whUser(RoleName::Factory))->get(route('warehouse.index'))->assertOk();
        $this->actingAs(User::factory()->create())->get(route('warehouse.index'))->assertForbidden();
    });

    test('the dashboard card counts the same orders and links to the same list', function () {
        whOrder(whPreform(), 'arrived');
        whOrder(whPreform(), 'arrived');
        whOrder(whPreform(), 'waiting');
        SupplierOrder::factory()->received()->create(['preform_id' => whPreform()->id]);

        expect(WarehouseOrderLog::inWarehouseCount())->toBe(3);

        $this->actingAs(whUser())
            ->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('stats.orders_in_warehouse', 3)
                ->where('links.orders_in_warehouse', route('warehouse.index', ['filter' => ['stage' => 'in_warehouse']], absolute: false)));
    });
});

describe('where else the state shows', function () {
    test('the delivery schedule marks the progress of each delivery', function () {
        $ready = whPreform('2026-11-12');
        whOrder($ready, 'arrived');
        $partly = whPreform('2026-11-12');
        whOrder($partly, 'arrived');
        whOrder($partly, 'waiting');
        $none = whPreform('2026-11-12');

        $this->actingAs(whUser())
            ->get(route('deliveries.index', ['date' => '2026-11-12']))
            ->assertInertia(fn (Assert $page) => $page
                ->where('days.0.deliveries', function ($deliveries) use ($ready, $partly, $none) {
                    $deliveries = collect($deliveries);

                    return $deliveries->firstWhere('id', $ready->id)['warehouse_progress']['state'] === 'ready'
                        && $deliveries->firstWhere('id', $partly->id)['warehouse_progress'] === ['state' => 'partly', 'complete' => 1, 'total' => 2]
                        && $deliveries->firstWhere('id', $none->id)['warehouse_progress']['state'] === null;
                }));
    });

    test('the preform page carries its progress and each order its state', function () {
        $preform = whPreform('2026-11-12');
        whOrder($preform, 'arrived');
        whOrder($preform, 'waiting');
        SupplierOrder::factory()->create(['preform_id' => $preform->id]);

        $this->actingAs(whUser())
            ->get(route('preforms.show', $preform))
            ->assertInertia(fn (Assert $page) => $page
                ->where('preform.warehouse_progress', ['state' => 'partly', 'complete' => 1, 'total' => 3]));
    });

    test('an order page tells who may press the buttons', function () {
        $order = whOrder(whPreform(), 'waiting');

        $this->actingAs(whUser())
            ->get(route('production-orders.show', $order))
            ->assertInertia(fn (Assert $page) => $page
                ->where('order.warehouse.state', 'waiting')
                ->where('order.warehouse.can_change', true));

        $this->actingAs(whUser(RoleName::Factory))
            ->get(route('production-orders.show', $order))
            ->assertInertia(fn (Assert $page) => $page->where('order.warehouse.can_change', false));
    });

    test('an old order never touched is waiting by default', function () {
        expect(ProductionOrder::factory()->create(['preform_id' => whPreform()->id])->refresh()->warehouse_state)->toBe(WarehouseState::Waiting);
    });
});
