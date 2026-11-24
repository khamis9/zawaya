<?php

use App\Enums\RoleName;
use App\Models\Customer;
use App\Models\Supplier;
use App\Models\SupplierOrder;
use App\Models\SupplierPayment;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->travelTo('2026-11-10 09:00:00');
});

function spUser(RoleName $role = RoleName::Accounting): User
{
    return User::factory()->withRole($role)->create();
}

describe('the contact person', function () {
    test('is printed on the orders log and the statement', function () {
        $supplier = Supplier::factory()->create(['name' => 'Aleppo Fabrics', 'contact_person' => 'Samir Khoury']);
        SupplierOrder::factory()->for($supplier)->create(['total' => '100.00']);

        $this->actingAs(spUser())->get(route('print.supplier-orders-log'))->assertOk()->assertSee('Samir Khoury');
        $this->actingAs(spUser())->get(route('print.supplier-statement', $supplier))->assertOk()->assertSee('Samir Khoury')->assertSee(__('print.contact_person'));
    });

    test('is left out of the statement when there is none', function () {
        $supplier = Supplier::factory()->create(['contact_person' => null]);

        $this->actingAs(spUser())->get(route('print.supplier-statement', $supplier))->assertOk()->assertDontSee(__('print.contact_person'));
    });
});

describe('the supplier orders log', function () {
    test('prints the paper form\'s columns in landscape, Arabic by default', function () {
        $customer = Customer::factory()->create(['name' => 'Rima Haddad']);
        $supplier = Supplier::factory()->create(['name' => 'Aleppo Fabrics']);
        $order = SupplierOrder::factory()->for($supplier)->create([
            'customer_id' => $customer->id,
            'ordered_on' => '2026-11-01',
            'expected_on' => '2026-11-15',
            'voucher_number' => 'BN-4471',
            'total' => '331.00',
            'notes' => 'Colour: walnut',
        ]);
        $order->lines()->create(['position' => 0, 'description' => 'Marble top', 'quantity' => 2, 'unit_price' => '150.50', 'line_total' => '301.00']);

        $this->actingAs(spUser())
            ->get(route('print.supplier-orders-log'))
            ->assertOk()
            ->assertSee('<meta name="viewport" content="width=1123">', false)
            ->assertSee('A4 landscape')
            ->assertSee('dir="rtl"', false)
            ->assertSee(__('print.supplier_orders_title'))
            ->assertSee('Rima Haddad')
            ->assertSee('Aleppo Fabrics')
            ->assertSee('BN-4471')
            ->assertSee('Marble top')
            ->assertSee('Colour: walnut')
            ->assertSee('01/11/2026')
            ->assertSee('15/11/2026')
            ->assertSee('$331.00');
    });

    test('prints exactly what the filters select, and hides totals when asked', function () {
        $supplier = Supplier::factory()->create();
        SupplierOrder::factory()->for($supplier)->create(['voucher_number' => 'WAITING-1', 'total' => '123.00']);
        SupplierOrder::factory()->for($supplier)->received()->create(['voucher_number' => 'DONE-2', 'total' => '456.00']);

        // Waiting orders by default; the chosen filter replaces that.
        $this->actingAs(spUser())->get(route('print.supplier-orders-log'))
            ->assertSee('WAITING-1')->assertDontSee('DONE-2');
        $this->actingAs(spUser())->get(route('print.supplier-orders-log', ['filter' => ['status' => 'received']]))
            ->assertSee('DONE-2')->assertDontSee('WAITING-1');
        $this->actingAs(spUser())->get(route('print.supplier-orders-log', ['filter' => ['status' => 'all'], 'amounts' => 0]))
            ->assertSee('DONE-2')->assertSee('WAITING-1')->assertDontSee('$456.00')->assertDontSee('$123.00');
    });

    test('says so when nothing matches', function () {
        $this->actingAs(spUser())->get(route('print.supplier-orders-log'))->assertOk()->assertSee(__('print.empty_log'));
    });

    test('comes back as a PDF named after the day, with the same options', function () {
        $asked = fakePdfRenderer();

        $this->actingAs(spUser())
            ->get(route('print.supplier-orders-log', ['format' => 'pdf', 'filter' => ['status' => 'all'], 'download' => 1]))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('Content-Disposition', 'attachment; filename=supplier-orders-log-2026-11-10.pdf');

        expect($asked->url)->toBe(url('print/supplier-orders').'?filter%5Bstatus%5D=all');
    });
});

describe('the supplier statement', function () {
    test('prints the ledger with a running balance, voids struck through', function () {
        $supplier = Supplier::factory()->create(['name' => 'Aleppo Fabrics']);
        SupplierOrder::factory()->for($supplier)->create(['ordered_on' => '2026-11-01', 'total' => '500.00', 'voucher_number' => 'V-100']);
        SupplierPayment::factory()->for($supplier)->create(['amount' => '120.00', 'paid_on' => '2026-11-05']);
        SupplierPayment::factory()->for($supplier)->voided()->create(['amount' => '80.00', 'paid_on' => '2026-11-06']);

        $this->actingAs(spUser())
            ->get(route('print.supplier-statement', $supplier))
            ->assertOk()
            ->assertSee('<meta name="viewport" content="width=794">', false)
            ->assertSee('Aleppo Fabrics')
            ->assertSee(__('print.supplier_statement_title'))
            ->assertSee(__('supplier_orders.ledger.order_placed', ['number' => '#'.SupplierOrder::query()->value('id')]), false)
            ->assertSee('V-100')
            ->assertSee('$500.00')
            ->assertSee('$380.00')
            ->assertSee('Entered twice')
            ->assertSee('class="voided"', false);
    });

    test('comes back as a PDF named after the supplier and the day', function () {
        $asked = fakePdfRenderer();
        $supplier = Supplier::factory()->create();

        $this->actingAs(spUser())
            ->get(route('print.supplier-statement', ['supplier' => $supplier, 'format' => 'pdf', 'download' => 1]))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('Content-Disposition', 'attachment; filename=statement-supplier-'.$supplier->id.'-2026-11-10.pdf');

        expect($asked->url)->toBe(url('print/suppliers/'.$supplier->id.'/statement'));
    });
});

test('sales and the factory cannot print supplier documents, as a page or a PDF', function (RoleName $role) {
    $supplier = Supplier::factory()->create();
    $user = spUser($role);

    $this->actingAs($user)->get(route('print.supplier-orders-log'))->assertForbidden();
    $this->actingAs($user)->get(route('print.supplier-orders-log', ['format' => 'pdf']))->assertForbidden();
    $this->actingAs($user)->get(route('print.supplier-statement', $supplier))->assertForbidden();
    $this->actingAs($user)->get(route('print.supplier-statement', ['supplier' => $supplier, 'format' => 'pdf']))->assertForbidden();
})->with([RoleName::Sales, RoleName::Factory]);

test('guests are sent to the login page', function () {
    $supplier = Supplier::factory()->create();

    $this->get(route('print.supplier-orders-log'))->assertRedirect(route('login'));
    $this->get(route('print.supplier-statement', $supplier))->assertRedirect(route('login'));
});
