<?php

use App\Enums\PreformStatus;
use App\Enums\RoleName;
use App\Models\Area;
use App\Models\Customer;
use App\Models\FurnitureModel;
use App\Models\Preform;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->travelTo('2026-11-10 09:00:00');
});

function logSales(): User
{
    return User::factory()->withRole(RoleName::Sales)->create();
}

/**
 * @param  array<string, mixed>  $attributes
 */
function logPreform(string $deliveryDate, array $attributes = []): Preform
{
    return Preform::factory()->create(['delivery_date' => $deliveryDate, 'order_date' => '2026-11-01', ...$attributes]);
}

describe('contents', function () {
    test('lists active and pending preforms, oldest delivery first, and nothing else', function () {
        $later = logPreform('2026-11-20');
        $sooner = logPreform('2026-11-12', ['status' => PreformStatus::Pending]);
        logPreform('2026-11-14', ['status' => PreformStatus::Archived]);
        Preform::factory()->cancelled()->create(['delivery_date' => '2026-11-15']);
        logPreform('2026-11-16')->delete();

        $this->actingAs(logSales())
            ->get(route('showroom-orders.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('showroom-orders/index')
                ->has('orders.data', 2)
                ->where('orders.data.0.id', $sooner->id)
                ->where('orders.data.0.status', 'pending')
                ->where('orders.data.1.id', $later->id));
    });

    test('a row has what the paper form has, a summary of the lines, and no money', function () {
        $preform = logPreform('2026-11-12');
        $model = FurnitureModel::factory()->create();
        $preform->lines()->create(['furniture_model_id' => $model->id, 'item_name' => 'Milano', 'sale_unit' => 'set', 'color' => 'Sage', 'quantity' => 1, 'unit_price' => '900', 'line_total' => '900']);
        $line = $preform->lines()->create(['furniture_model_id' => $model->id, 'item_name' => 'Bed room', 'sale_unit' => 'pieces', 'quantity' => 1, 'line_total' => '500']);
        $line->pieces()->create(['piece_name' => 'Nightstand', 'quantity' => 2, 'unit_price' => '250', 'line_total' => '500']);

        $response = $this->actingAs(logSales())->get(route('showroom-orders.index'));

        $response->assertInertia(fn (Assert $page) => $page
            ->where('orders.data.0.customer_name', $preform->customer->name)
            ->where('orders.data.0.area', $preform->customer->area->name)
            ->where('orders.data.0.order_date', '2026-11-01')
            ->where('orders.data.0.delivery_date', '2026-11-12')
            ->where('orders.data.0.lines.0.kind', 'set')
            ->where('orders.data.0.lines.0.color', 'Sage')
            ->where('orders.data.0.lines.1.pieces.0', ['name' => 'Nightstand', 'quantity' => 2]));

        expect(json_encode($response->viewData('page')['props']['orders']['data']))
            ->not->toContain('total')->not->toContain('unit_price')->not->toContain('remaining');
    });

    test('counts the orders of each delivery date across the whole selection', function () {
        logPreform('2026-11-12');
        logPreform('2026-11-12');
        logPreform('2026-11-13');

        $this->actingAs(logSales())
            ->get(route('showroom-orders.index', ['per_page' => 50]))
            ->assertInertia(fn (Assert $page) => $page->where('date_counts', ['2026-11-12' => 2, '2026-11-13' => 1]));
    });
});

describe('filters', function () {
    test('shows today onward by default, and every date on request', function () {
        $past = logPreform('2026-11-02');
        $today = logPreform('2026-11-10');
        $future = logPreform('2026-11-30');
        $sales = logSales();

        $this->actingAs($sales)->get(route('showroom-orders.index'))
            ->assertInertia(fn (Assert $page) => $page->has('orders.data', 2)->where('orders.data.0.id', $today->id)->where('orders.data.1.id', $future->id));

        $this->actingAs($sales)->get(route('showroom-orders.index', ['filter' => ['period' => 'all']]))
            ->assertInertia(fn (Assert $page) => $page->has('orders.data', 3)->where('orders.data.0.id', $past->id));
    });

    test('a chosen date range replaces "from today"', function () {
        $past = logPreform('2026-11-02');
        logPreform('2026-11-30');

        $this->actingAs(logSales())
            ->get(route('showroom-orders.index', ['filter' => ['delivery_from' => '2026-11-01', 'delivery_to' => '2026-11-05']]))
            ->assertInertia(fn (Assert $page) => $page->has('orders.data', 1)->where('orders.data.0.id', $past->id));
    });

    test('filters by status and by area', function () {
        $area = Area::factory()->create();
        $pending = logPreform('2026-11-12', ['status' => PreformStatus::Pending, 'customer_id' => Customer::factory()->create(['area_id' => $area->id])]);
        logPreform('2026-11-13');
        $sales = logSales();

        $this->actingAs($sales)->get(route('showroom-orders.index', ['filter' => ['status' => 'pending']]))
            ->assertInertia(fn (Assert $page) => $page->has('orders.data', 1)->where('orders.data.0.id', $pending->id));

        $this->actingAs($sales)->get(route('showroom-orders.index', ['filter' => ['area' => (string) $area->id]]))
            ->assertInertia(fn (Assert $page) => $page->has('orders.data', 1)->where('orders.data.0.id', $pending->id));
    });

    test('searches by customer name, phone and preform number', function () {
        $maya = logPreform('2026-11-12', ['customer_id' => Customer::factory()->create(['name' => 'Maya Haddad', 'phone' => '03123456'])]);
        logPreform('2026-11-13', ['customer_id' => Customer::factory()->create(['name' => 'Omar Saad', 'phone' => '71987654'])]);
        $sales = logSales();

        foreach (['Maya', '03 123 456', '#'.$maya->number] as $term) {
            $this->actingAs($sales)->get(route('showroom-orders.index', ['search' => $term]))
                ->assertInertia(fn (Assert $page) => $page->has('orders.data', 1)->where('orders.data.0.id', $maya->id));
        }
    });
});

describe('access', function () {
    test('sales opens the log, accounting and the factory do not', function () {
        $this->actingAs(logSales())->get(route('showroom-orders.index'))->assertOk();
        $this->actingAs(User::factory()->withRole(RoleName::Accounting)->create())->get(route('showroom-orders.index'))->assertForbidden();
        $this->actingAs(User::factory()->withRole(RoleName::Factory)->create())->get(route('showroom-orders.index'))->assertForbidden();
    });

    test('the log is read-only: there is no route to change it', function () {
        $preform = logPreform('2026-11-12');

        $this->actingAs(logSales())->put('/showroom-orders/'.$preform->id, ['delivery_date' => '2026-12-31'])->assertNotFound();
        $this->actingAs(logSales())->post('/showroom-orders', ['delivery_date' => '2026-12-31'])->assertNotFound();

        expect($preform->fresh()->delivery_date->toDateString())->toBe('2026-11-12');
    });
});
