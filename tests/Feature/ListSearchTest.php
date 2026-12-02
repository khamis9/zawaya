<?php

use App\Enums\RoleName;
use App\Models\Customer;
use App\Models\FurnitureModel;
use App\Models\MaintenanceRequest;
use App\Models\Preform;
use App\Models\ProductionOrder;
use App\Models\ShowroomDisplayItem;
use App\Models\StockItem;
use App\Models\Supplier;
use App\Models\SupplierOrder;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Every list's search finds what it should: English and Arabic names (partial,
 * letter variants, any word order), and a match that the list's default view
 * (the Active tab, "Unfinished", "Upcoming"...) would otherwise hide.
 */

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
});

/**
 * The ids a list shows for a search, whatever its data prop is called.
 *
 * @return list<int>
 */
function listedIds(object $test, RoleName $role, string $route, string $search): array
{
    $ids = [];

    $test->actingAs(User::factory()->withRole($role)->create())
        ->get(route($route, ['search' => $search]))
        ->assertOk()
        ->assertInertia(function (Assert $page) use (&$ids) {
            foreach ($page->toArray()['props'] as $name => $value) {
                if ($name !== 'table' && is_array($value) && array_key_exists('data', $value)) {
                    $ids = collect($value['data'])->pluck('id')->all();
                }
            }

            return $page;
        });

    return $ids;
}

/**
 * Lists that match on a customer's name: a record the list's default view hides.
 *
 * @return array<string, array{0: RoleName, 1: string, 2: Closure(Customer): int}>
 */
function customerLists(): array
{
    return [
        'customers' => [RoleName::Sales, 'customers.index', fn (Customer $customer) => $customer->id],
        'preforms' => [RoleName::Sales, 'preforms.index', fn (Customer $customer) => Preform::factory()->for($customer)->archived()->create()->id],
        'showroom orders' => [RoleName::Sales, 'showroom-orders.index', fn (Customer $customer) => Preform::factory()->for($customer)->create(['delivery_date' => '2020-01-01'])->id],
        'warehouse' => [RoleName::Sales, 'warehouse.index', fn (Customer $customer) => ProductionOrder::factory()->arrived()->create(['preform_id' => Preform::factory()->for($customer)->create()->id])->id],
        'production orders' => [RoleName::Sales, 'production-orders.index', fn (Customer $customer) => ProductionOrder::factory()->create(['preform_id' => Preform::factory()->for($customer)->create()->id])->id],
        'maintenance' => [RoleName::Sales, 'maintenance.index', fn (Customer $customer) => MaintenanceRequest::factory()->done()->create(['customer_id' => $customer->id])->id],
        'supplier orders' => [RoleName::Accounting, 'supplier-orders.index', fn (Customer $customer) => SupplierOrder::factory()->received()->create(['customer_id' => $customer->id])->id],
        // A customer who owes nothing: the default "owing" view hides them.
        'customer accounts' => [RoleName::Accounting, 'customer-accounts.index', function (Customer $customer): int {
            Preform::factory()->for($customer)->create(['total' => '0.00']);

            return $customer->id;
        }],
    ];
}

test('a list finds a customer by an English name, partly and in any order', function (string $list, string $term) {
    [$role, $route, $make] = customerLists()[$list];
    $customer = Customer::factory()->create(['name' => 'Rami Haddad']);
    $id = $make($customer);
    Customer::factory()->create(['name' => 'Nadia Khoury']);

    expect(listedIds($this, $role, $route, $term))->toBe([$id]);
})->with(function () {
    foreach (array_keys(customerLists()) as $list) {
        foreach (['hadd', 'RAMI', 'haddad rami'] as $term) {
            yield "$list: $term" => [$list, $term];
        }
    }
});

test('a list finds a customer by an Arabic name, ignoring letter variants and word order', function (string $list, string $term) {
    [$role, $route, $make] = customerLists()[$list];
    $customer = Customer::factory()->create(['name' => 'أحمد الأيوبي']);
    $id = $make($customer);
    Customer::factory()->create(['name' => 'نادية خوري']);

    expect(listedIds($this, $role, $route, $term))->toBe([$id]);
})->with(function () {
    foreach (array_keys(customerLists()) as $list) {
        foreach (['احمد', 'أَحمَد', 'الايوبي احمد'] as $term) {
            yield "$list: $term" => [$list, $term];
        }
    }
});

test('a list finds a customer by phone, however it is typed', function (string $list, string $term) {
    [$role, $route, $make] = customerLists()[$list];
    $customer = Customer::factory()->create(['phone' => '03123456']);
    $id = $make($customer);
    Customer::factory()->create(['phone' => '71999888']);

    expect(listedIds($this, $role, $route, $term))->toBe([$id]);
})->with(function () {
    foreach (array_keys(customerLists()) as $list) {
        foreach (['03 123 456', '+961 3 123 456', '٠٣١٢٣٤٥٦'] as $term) {
            yield "$list: $term" => [$list, $term];
        }
    }
});

describe('lists of named things', function () {
    test('suppliers by name or contact, in English and Arabic', function (string $term) {
        $match = Supplier::factory()->inactive()->create(['name' => 'Haddad Wood Supplies', 'contact_person' => 'أحمد الأيوبي']);
        Supplier::factory()->create(['name' => 'Other Trading', 'contact_person' => 'Someone']);

        expect(listedIds($this, RoleName::Accounting, 'suppliers.index', $term))->toBe([$match->id]);
    })->with(['wood haddad', 'HADDAD', 'احمد', 'الايوبي']);

    test('models by name, in English and Arabic', function (string $term, string $name) {
        $match = FurnitureModel::factory()->inactive()->create(['name' => $name]);
        FurnitureModel::factory()->create(['name' => 'Nordic']);

        expect(listedIds($this, RoleName::Sales, 'models.index', $term))->toBe([$match->id]);
    })->with([
        'English, reversed' => ['haddad royal', 'Royal Haddad'],
        'English, upper case' => ['ROYAL', 'Royal Haddad'],
        'Arabic variants' => ['الاميره', 'غرفة نوم الأميرة'],
        'Arabic, reversed' => ['نوم غرفه', 'غرفة نوم الأميرة'],
    ]);

    test('showroom display items by their model, past the on-display default', function () {
        $item = ShowroomDisplayItem::factory()->sold()->create(['furniture_model_id' => FurnitureModel::factory()->create(['name' => 'Haddad Royal'])->id]);
        ShowroomDisplayItem::factory()->create();

        expect(listedIds($this, RoleName::Sales, 'showroom-display.index', 'royal haddad'))->toBe([$item->id]);
    });

    test('ready stock by name, past the in-stock default', function () {
        $item = StockItem::factory()->sold()->create(['name' => 'Oak dining table']);
        StockItem::factory()->create(['name' => 'Velvet armchair']);

        expect(listedIds($this, RoleName::Sales, 'warehouse.stock.index', 'dining'))->toBe([$item->id]);
    });

    test('supplier orders by supplier, past the ordered default', function () {
        $order = SupplierOrder::factory()->received()->for(Supplier::factory()->create(['name' => 'Haddad Wood Supplies']))->create();
        SupplierOrder::factory()->create();

        expect(listedIds($this, RoleName::Accounting, 'supplier-orders.index', 'wood haddad'))->toBe([$order->id]);
    });
});

test('a status chosen while searching still narrows the list', function () {
    $customer = Customer::factory()->create(['name' => 'Rami Haddad']);
    MaintenanceRequest::factory()->create(['customer_id' => $customer->id]);
    $done = MaintenanceRequest::factory()->done()->create(['customer_id' => $customer->id]);

    $this->actingAs(User::factory()->withRole(RoleName::Sales)->create())
        ->get(route('maintenance.index', ['search' => 'haddad', 'filter' => ['status' => 'done']]))
        ->assertInertia(fn (Assert $page) => $page->has('requests.data', 1)->where('requests.data.0.id', $done->id));
});
