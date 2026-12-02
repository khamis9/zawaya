<?php

use App\Enums\RoleName;
use App\Models\MaintenanceRequest;
use App\Models\Preform;
use App\Models\ProductionOrder;
use App\Models\SupplierOrder;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Inertia\Testing\AssertableInertia as Assert;

test('guests are redirected to the login page', function () {
    $response = $this->get(route('dashboard'));
    $response->assertRedirect(route('login'));
});

test('authenticated users can visit the dashboard', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    $response = $this->get(route('dashboard'));
    $response->assertOk();
});

describe('the figures', function () {
    beforeEach(function () {
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->travelTo('2026-11-10 09:00:00');
    });

    test('each card only reaches users with the matching permission', function (RoleName $role, array $expected) {
        $this->actingAs(User::factory()->withRole($role)->create())
            ->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('dashboard')
                ->where('stats', fn ($stats) => collect($stats)->keys()->sort()->values()->all() === collect($expected)->sort()->values()->all()));
    })->with([
        'admin sees everything' => [RoleName::Admin, ['open_preforms', 'pending_preforms', 'deliveries_this_week', 'outstanding_balance', 'collected_this_month', 'owed_to_suppliers', 'supplier_orders_awaiting', 'orders_in_warehouse', 'open_maintenance']],
        'sales sees no money and no supplier figures' => [RoleName::Sales, ['open_preforms', 'pending_preforms', 'deliveries_this_week', 'orders_in_warehouse', 'open_maintenance']],
        'accounting sees money but not maintenance' => [RoleName::Accounting, ['open_preforms', 'pending_preforms', 'deliveries_this_week', 'outstanding_balance', 'collected_this_month', 'owed_to_suppliers', 'supplier_orders_awaiting', 'orders_in_warehouse']],
        'the factory sees the warehouse only' => [RoleName::Factory, ['orders_in_warehouse']],
    ]);

    test('the warehouse and maintenance cards use the same calculation as their lists', function () {
        // Orders count, not preforms: two arrived orders of one preform are two.
        $first = Preform::factory()->create();
        ProductionOrder::factory()->count(2)->arrived()->create(['preform_id' => $first->id]);
        Preform::factory()->create();
        ProductionOrder::factory()->arrived()->create(['preform_id' => Preform::factory()->pending()->create()->id]);
        ProductionOrder::factory()->arrived()->create(['preform_id' => Preform::factory()->archived()->create()->id]);
        ProductionOrder::factory()->sent()->create(['preform_id' => Preform::factory()->create()->id]);

        MaintenanceRequest::factory()->count(2)->create();
        MaintenanceRequest::factory()->scheduled()->create();
        MaintenanceRequest::factory()->done()->create();
        MaintenanceRequest::factory()->cancelled()->create();
        MaintenanceRequest::factory()->create()->delete();

        $admin = User::factory()->withRole(RoleName::Admin)->create();

        $this->actingAs($admin)->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('stats.orders_in_warehouse', 3)
                ->where('stats.open_maintenance', 3));

        $this->actingAs($admin)->get(route('warehouse.index'))
            ->assertInertia(fn (Assert $page) => $page->where('orders.meta.total', 3));
        $this->actingAs($admin)->get(route('maintenance.index'))
            ->assertInertia(fn (Assert $page) => $page->where('requests.meta.total', 3));
    });

    test('the preform, delivery and supplier cards agree with their modules too', function () {
        Preform::factory()->count(3)->create(['delivery_date' => '2026-11-12']);
        Preform::factory()->create(['delivery_date' => '2026-11-30']);
        Preform::factory()->pending()->count(2)->create();
        SupplierOrder::factory()->count(2)->create();
        SupplierOrder::factory()->received()->create();

        $admin = User::factory()->withRole(RoleName::Admin)->create();

        $this->actingAs($admin)->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('stats.open_preforms', 4)
                ->where('stats.pending_preforms', 2)
                ->where('stats.deliveries_this_week', 3)
                ->where('stats.supplier_orders_awaiting', 2));

        $this->actingAs($admin)->get(route('preforms.index'))
            ->assertInertia(fn (Assert $page) => $page->where('preforms.meta.total', 4));
        $this->actingAs($admin)->get(route('preforms.index', ['filter' => ['status' => 'pending']]))
            ->assertInertia(fn (Assert $page) => $page->where('preforms.meta.total', 2));
        $this->actingAs($admin)->get(route('supplier-orders.index'))
            ->assertInertia(fn (Assert $page) => $page->where('orders.meta.total', 2));
        $this->actingAs($admin)->get(route('deliveries.index', ['view' => 'week', 'date' => '2026-11-12']))
            // The strip loads a window of days; this week is its Monday to Sunday.
            ->assertInertia(fn (Assert $page) => $page->where('days', fn ($days) => collect($days)
                ->whereBetween('date', ['2026-11-09', '2026-11-15'])
                ->sum(fn ($day) => count($day['deliveries'])) === 3));
    });
});
