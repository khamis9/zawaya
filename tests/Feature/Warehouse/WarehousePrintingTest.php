<?php

use App\Enums\RoleName;
use App\Models\Area;
use App\Models\Customer;
use App\Models\MaintenanceRequest;
use App\Models\Preform;
use App\Models\ProductionOrder;
use App\Models\StockItem;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->travelTo('2026-11-10 09:00:00');
});

function wpUser(RoleName $role = RoleName::Sales): User
{
    return User::factory()->withRole($role)->create();
}

describe('the warehouse list (form 07)', function () {
    test('prints name, order, in warehouse, receipt date, delivery date and notes in landscape, Arabic by default', function () {
        $customer = Customer::factory()->create(['name' => 'Rima Haddad']);
        $preform = Preform::factory()->create([
            'customer_id' => $customer->id,
            'order_date' => '2026-11-01',
            'delivery_date' => '2026-11-20',
        ]);
        ProductionOrder::factory()->arrived('2026-11-09')->create(['preform_id' => $preform->id, 'model_name' => 'Milano sofa', 'warehouse_note' => 'Boxed, one cushion missing']);

        $this->actingAs(wpUser())
            ->get(route('print.warehouse-orders'))
            ->assertOk()
            ->assertSee('<meta name="viewport" content="width=1123">', false)
            ->assertSee('A4 landscape')
            ->assertSee('dir="rtl"', false)
            ->assertSee(__('print.warehouse_orders_title'))
            ->assertSee(__('print.in_warehouse'))
            ->assertSee('Rima Haddad')
            ->assertSee('Milano sofa')
            ->assertSee('09/11/2026')
            ->assertSee('20/11/2026')
            ->assertSee('Boxed, one cushion missing')
            ->assertSee('#'.$preform->number);
    });

    test('prints exactly what the filters select, with a "not received yet" list too', function () {
        $in = Preform::factory()->create();
        $waiting = Preform::factory()->create();
        ProductionOrder::factory()->arrived('2026-11-09')->create(['preform_id' => $in->id]);
        ProductionOrder::factory()->sent()->create(['preform_id' => $waiting->id]);
        $in->customer->update(['name' => 'Inside Customer']);
        $waiting->customer->update(['name' => 'Waiting Customer']);

        $this->actingAs(wpUser())->get(route('print.warehouse-orders'))
            ->assertSee('Inside Customer')->assertDontSee('Waiting Customer');
        $this->actingAs(wpUser())->get(route('print.warehouse-orders', ['filter' => ['stage' => 'waiting']]))
            ->assertSee('Waiting Customer')->assertDontSee('Inside Customer')->assertSee(__('print.warehouse_state.waiting'));
    });

    test('never prints prices, payments or phone numbers (the factory can print it)', function () {
        $customer = Customer::factory()->create(['phone' => '03123456']);
        $preform = Preform::factory()->create(['customer_id' => $customer->id, 'total' => '4321.00']);
        ProductionOrder::factory()->arrived('2026-11-09')->create(['preform_id' => $preform->id]);

        $this->actingAs(wpUser(RoleName::Factory))
            ->get(route('print.warehouse-orders'))
            ->assertOk()
            ->assertDontSee('4,321.00')
            ->assertDontSee('03 123 456')
            ->assertDontSee('03123456');
    });

    test('says so when nothing matches', function () {
        $this->actingAs(wpUser())->get(route('print.warehouse-orders'))->assertOk()->assertSee(__('print.empty_log'));
    });

    test('comes back as a PDF named after the day, with the same options', function () {
        $asked = fakePdfRenderer();

        $this->actingAs(wpUser())
            ->get(route('print.warehouse-orders', ['format' => 'pdf', 'filter' => ['stage' => 'waiting'], 'download' => 1]))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('Content-Disposition', 'attachment; filename=warehouse-orders-2026-11-10.pdf');

        expect($asked->url)->toBe(url('print/warehouse').'?filter%5Bstage%5D=waiting');
    });

    test('needs warehouse.view', function () {
        $this->actingAs(User::factory()->create())->get(route('print.warehouse-orders'))->assertForbidden();
        $this->actingAs(User::factory()->create())->get(route('print.warehouse-orders', ['format' => 'pdf']))->assertForbidden();
    });

    test('guests are sent to the login page', function () {
        $this->get(route('print.warehouse-orders'))->assertRedirect(route('login'));
    });
});

describe('the stock list', function () {
    test('prints item, quantity, colour, date in, place, notes and status in landscape', function () {
        $item = StockItem::factory()->create([
            'name' => 'Corner sofa',
            'quantity' => 2,
            'color' => 'Beige',
            'stocked_on' => '2026-11-05',
            'location' => 'Shelf 3',
            'notes' => 'Wrapped in plastic',
        ]);
        $item->pieces()->createMany([
            ['name' => '3-seater', 'quantity' => 1, 'position' => 0],
            ['name' => 'pouf', 'quantity' => 1, 'position' => 1],
        ]);

        $this->actingAs(wpUser())
            ->get(route('print.stock-list'))
            ->assertOk()
            ->assertSee('A4 landscape')
            ->assertSee('dir="rtl"', false)
            ->assertSee(__('print.stock_title'))
            ->assertSee('Corner sofa')
            ->assertSee('1 × 3-seater, 1 × pouf')
            ->assertSee('Beige')
            ->assertSee('05/11/2026')
            ->assertSee('Shelf 3')
            ->assertSee('Wrapped in plastic')
            ->assertSee(__('warehouse.stock.statuses.in_stock'))
            ->assertSee(__('print.stock_count', ['items' => 1, 'units' => 2]));
    });

    test('prints exactly what the filters select', function () {
        StockItem::factory()->create(['name' => 'Kept sofa']);
        StockItem::factory()->sold()->create(['name' => 'Gone sofa']);

        $this->actingAs(wpUser())->get(route('print.stock-list'))->assertSee('Kept sofa')->assertDontSee('Gone sofa');
        $this->actingAs(wpUser())->get(route('print.stock-list', ['filter' => ['status' => 'sold']]))->assertSee('Gone sofa')->assertDontSee('Kept sofa');
    });

    test('says so when there is nothing, and comes back as a PDF', function () {
        $this->actingAs(wpUser())->get(route('print.stock-list'))->assertOk()->assertSee(__('print.empty_stock'));

        $asked = fakePdfRenderer();

        $this->actingAs(wpUser())
            ->get(route('print.stock-list', ['format' => 'pdf']))
            ->assertOk()
            ->assertHeader('Content-Disposition', 'inline; filename=warehouse-stock-2026-11-10.pdf');

        expect($asked->url)->toBe(url('print/warehouse/stock'));
    });

    test('needs warehouse.view', function () {
        $this->actingAs(User::factory()->create())->get(route('print.stock-list'))->assertForbidden();
    });
});

describe('the maintenance list (form 06)', function () {
    test('prints customer, phone, request date, visit date, area and details in landscape', function () {
        $customer = Customer::factory()->create(['name' => 'Rima Haddad', 'phone' => '03123456', 'area_id' => Area::factory()->create(['name' => 'Achrafieh'])->id]);
        MaintenanceRequest::factory()->scheduled('2026-11-14')->create([
            'customer_id' => $customer->id,
            'requested_on' => '2026-11-08',
            'details' => 'Loose leg on the sofa',
            'handled_by' => 'Abu Ali',
        ]);

        $this->actingAs(wpUser())
            ->get(route('print.maintenance-list'))
            ->assertOk()
            ->assertSee('<meta name="viewport" content="width=1123">', false)
            ->assertSee('A4 landscape')
            ->assertSee('dir="rtl"', false)
            ->assertSee(__('print.maintenance_title'))
            ->assertSee('Rima Haddad')
            ->assertSee('03 123 456')
            ->assertSee('08/11/2026')
            ->assertSee('14/11/2026')
            ->assertSee('Achrafieh')
            ->assertSee('Loose leg on the sofa')
            ->assertSee('Abu Ali')
            ->assertSee(__('maintenance.statuses.scheduled'))
            ->assertDontSee('$');
    });

    test('prints exactly what the filters select', function () {
        MaintenanceRequest::factory()->create(['details' => 'Open problem']);
        MaintenanceRequest::factory()->done()->create(['details' => 'Fixed problem']);

        $this->actingAs(wpUser())->get(route('print.maintenance-list'))->assertSee('Open problem')->assertDontSee('Fixed problem');
        $this->actingAs(wpUser())->get(route('print.maintenance-list', ['filter' => ['status' => 'done']]))->assertSee('Fixed problem')->assertDontSee('Open problem');
        $this->actingAs(wpUser())->get(route('print.maintenance-list', ['filter' => ['status' => 'all']]))->assertSee('Open problem')->assertSee('Fixed problem');
    });

    test('says so when nothing matches, and comes back as a PDF', function () {
        $this->actingAs(wpUser())->get(route('print.maintenance-list'))->assertOk()->assertSee(__('print.empty_maintenance'));

        $asked = fakePdfRenderer();

        $this->actingAs(wpUser())
            ->get(route('print.maintenance-list', ['format' => 'pdf', 'download' => 1, 'lang' => 'en']))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('Content-Disposition', 'attachment; filename=maintenance-schedule-2026-11-10.pdf');

        expect($asked->url)->toBe(url('print/maintenance').'?lang=en');
    });

    test('needs maintenance.view: accounting and the factory can not print it', function () {
        foreach ([RoleName::Accounting, RoleName::Factory] as $role) {
            $this->actingAs(wpUser($role))->get(route('print.maintenance-list'))->assertForbidden();
        }
    });
});
