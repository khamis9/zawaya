<?php

use App\Enums\RoleName;
use App\Models\MaintenanceRequest;
use App\Models\Preform;
use App\Models\ProductionOrder;
use App\Models\Supplier;
use App\Models\SupplierOrder;
use App\Models\SupplierPayment;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->travelTo('2026-11-10 09:00:00');
});

/**
 * @return array<string, string>
 */
function dashboardLinks(object $test, User $user): array
{
    $links = [];

    $test->actingAs($user)->get(route('dashboard'))
        ->assertInertia(function (Assert $page) use (&$links) {
            $page->where('links', function ($shown) use (&$links): bool {
                $links = (array) json_decode(json_encode($shown), true);

                return true;
            });
        });

    return $links;
}

describe('which cards link', function () {
    test('a card links only where the viewer can open its list', function (RoleName $role, array $expected) {
        $links = dashboardLinks($this, User::factory()->withRole($role)->create());

        expect(array_keys($links))->toEqualCanonicalizing($expected);
    })->with([
        'admin' => [RoleName::Admin, ['open_preforms', 'pending_preforms', 'deliveries_this_week', 'orders_in_warehouse', 'outstanding_balance', 'collected_this_month', 'supplier_orders_awaiting', 'owed_to_suppliers', 'open_maintenance']],
        'sales' => [RoleName::Sales, ['open_preforms', 'pending_preforms', 'deliveries_this_week', 'orders_in_warehouse', 'open_maintenance']],
        'accounting' => [RoleName::Accounting, ['open_preforms', 'pending_preforms', 'deliveries_this_week', 'orders_in_warehouse', 'outstanding_balance', 'collected_this_month', 'supplier_orders_awaiting', 'owed_to_suppliers']],
        'factory' => [RoleName::Factory, ['orders_in_warehouse']],
    ]);

    test('every link opens, and carries the filter that matches its figure', function () {
        Preform::factory()->count(3)->create(['delivery_date' => '2026-11-12']);
        Preform::factory()->pending()->count(2)->create();
        Preform::factory()->count(2)->create()->each(fn (Preform $preform) => ProductionOrder::factory()->arrived()->create(['preform_id' => $preform->id]));
        MaintenanceRequest::factory()->count(2)->create();
        MaintenanceRequest::factory()->done()->create();
        SupplierOrder::factory()->count(2)->create();
        SupplierOrder::factory()->received()->create();

        $admin = User::factory()->withRole(RoleName::Admin)->create();
        $links = dashboardLinks($this, $admin);

        // Same filter as the card's figure, so the list holds as many rows.
        $this->actingAs($admin)->get($links['open_preforms'])
            ->assertInertia(fn (Assert $page) => $page->where('preforms.meta.total', 5)->where('table.filters.status', 'active'));
        $this->actingAs($admin)->get($links['pending_preforms'])
            ->assertInertia(fn (Assert $page) => $page->where('preforms.meta.total', 2)->where('table.filters.status', 'pending'));
        $this->actingAs($admin)->get($links['orders_in_warehouse'])
            ->assertInertia(fn (Assert $page) => $page->where('orders.meta.total', 2));
        $this->actingAs($admin)->get($links['open_maintenance'])
            ->assertInertia(fn (Assert $page) => $page->where('requests.meta.total', 2));
        $this->actingAs($admin)->get($links['supplier_orders_awaiting'])
            ->assertInertia(fn (Assert $page) => $page->where('orders.meta.total', 2));
        $this->actingAs($admin)->get($links['outstanding_balance'])
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('table.filters.balance', 'owing'));
        $this->actingAs($admin)->get($links['collected_this_month'])
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('table.filters.balance', 'all'));
        $this->actingAs($admin)->get($links['deliveries_this_week'])
            ->assertInertia(fn (Assert $page) => $page
                ->where('view', 'week')
                // The strip starts on this week's Monday.
                ->where('date', '2026-11-09'));
    });

    test('the supplier card opens the suppliers we owe, biggest balance first', function () {
        $owed = Supplier::factory()->create(['name' => 'Owed Ltd']);
        $square = Supplier::factory()->create(['name' => 'Square Ltd']);
        $paidAhead = Supplier::factory()->create(['name' => 'Ahead Ltd']);
        SupplierOrder::factory()->for($owed)->create(['total' => '300.00']);
        SupplierOrder::factory()->for($square)->create(['total' => '100.00']);
        SupplierOrder::factory()->for($paidAhead)->create(['total' => '50.00']);
        SupplierPayment::factory()->for($square)->create(['amount' => '100.00', 'paid_on' => '2026-11-09']);
        SupplierPayment::factory()->for($paidAhead)->create(['amount' => '80.00', 'paid_on' => '2026-11-09', 'is_advance' => true]);

        $admin = User::factory()->withRole(RoleName::Admin)->create();
        $links = dashboardLinks($this, $admin);

        $this->actingAs($admin)->get($links['owed_to_suppliers'])
            ->assertInertia(fn (Assert $page) => $page
                ->where('suppliers.meta.total', 1)
                ->where('suppliers.data.0.name', 'Owed Ltd'));
    });
});

describe('delivery highlight', function () {
    test('the deliveries page passes on the delivery to flash, and nothing else', function (mixed $highlight, ?int $expected) {
        $this->actingAs(User::factory()->withRole(RoleName::Sales)->create())
            ->get(route('deliveries.index', ['date' => '2026-11-12', 'highlight' => $highlight]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('highlight', $expected)->where('date', '2026-11-12'));
    })->with([
        'an id' => ['42', 42],
        'text' => ['abc', null],
        'a list' => [['1', '2'], null],
        'nothing' => [null, null],
    ]);
});

describe('what the weekly plan titles open', function () {
    test('the factory title lists the week\'s orders, and the money title customers quiet for 30 days', function () {
        $inWeek = Preform::factory()->create(['delivery_date' => '2026-11-12']);
        $later = Preform::factory()->create(['delivery_date' => '2026-11-20']);
        ProductionOrder::factory()->for($inWeek)->create();
        ProductionOrder::factory()->for($later)->create();

        $admin = User::factory()->withRole(RoleName::Admin)->create();

        $this->actingAs($admin)
            ->get(route('production-orders.index', ['filter' => ['delivery_from' => '2026-11-09', 'delivery_to' => '2026-11-15']]))
            ->assertInertia(fn (Assert $page) => $page->where('orders.meta.total', 1));

        $this->actingAs($admin)
            ->get(route('customer-accounts.index', ['filter' => ['balance' => 'owing', 'quiet' => '30']]))
            ->assertOk();
    });
});
