<?php

use App\Actions\SupplierOrders\ChangeSupplierOrderStatus;
use App\Actions\SupplierOrders\SaveSupplierOrder;
use App\Enums\RoleName;
use App\Models\Customer;
use App\Models\Preform;
use App\Models\PreformLine;
use App\Models\Supplier;
use App\Models\SupplierOrder;
use App\Models\User;
use App\Support\Money;
use App\Support\PreformProfit;
use App\Support\PreformProfits;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\Request;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->admin = User::factory()->withRole(RoleName::Admin)->create();
    $this->supplier = Supplier::factory()->create();
});

/**
 * A preform whose totals follow its lines and a discount in dollars.
 *
 * @param  list<array<string, mixed>>  $lines  each with `total`, and optionally `source` and `cost`
 * @param  array<string, mixed>  $attributes
 */
function profitPreform(array $lines, string $discount = '0', array $attributes = []): Preform
{
    $subtotal = array_sum(array_map(fn (array $line): int => Money::toCents($line['total']), $lines));
    $preform = Preform::factory()->create([
        'subtotal' => Money::fromCents($subtotal),
        'discount_amount' => $discount,
        'total' => Money::fromCents($subtotal - Money::toCents($discount)),
        ...$attributes,
    ]);

    foreach ($lines as $position => $line) {
        $preform->lines()->create([
            'item_name' => 'Item '.($position + 1),
            'source' => $line['source'] ?? 'factory',
            'quantity' => 1,
            'unit_price' => $line['total'],
            'line_total' => $line['total'],
            'position' => $position,
            'cost_total' => $line['cost'] ?? null,
        ]);
    }

    return $preform;
}

/**
 * A supplier order of one line bought for a preform line.
 */
function bought(object $test, PreformLine $line, ?string $price): SupplierOrder
{
    return supplierOrderFor($test, $line->preform_id, $line->id, $line->item_name, $price);
}

/**
 * A supplier order for the preform whose line is linked to none of its lines.
 */
function unlinked(object $test, Preform $preform, ?string $price): SupplierOrder
{
    return supplierOrderFor($test, $preform->id, null, 'Extra fabric', $price);
}

function supplierOrderFor(object $test, int $preformId, ?int $lineId, string $description, ?string $price): SupplierOrder
{
    return SaveSupplierOrder::handle(null, [
        'supplier_id' => $test->supplier->id,
        'customer_id' => null,
        'preform_id' => $preformId,
        'ordered_on' => '2026-11-02',
        'expected_on' => null,
        'voucher_number' => null,
        'notes' => null,
    ], [[
        'id' => null,
        'preform_line_id' => $lineId,
        'supplier_item_id' => null,
        'description' => $description,
        'details' => null,
        'quantity' => 1,
        'unit_price' => $price,
    ]], $test->admin);
}

describe('the figures', function () {
    test('the discount is shared by line total and the last line takes the rounding', function () {
        $preform = profitPreform([
            ['total' => '100', 'cost' => '60'],
            ['total' => '100', 'cost' => '60'],
            ['total' => '100', 'cost' => '60'],
        ], discount: '10');

        $profit = PreformProfit::for($preform);

        expect(array_column($profit['lines'], 'discount_share'))->toBe([333, 333, 334])
            ->and(array_sum(array_column($profit['lines'], 'net')))->toBe(29000)
            ->and(array_column($profit['lines'], 'profit'))->toBe([3667, 3667, 3666])
            ->and($profit['profit'])->toBe(11000)
            ->and($profit['percent'])->toBe(37.9)
            ->and($profit['missing'])->toBeFalse();
    });

    test('a supplier line costs what the orders linked to it add up to, cancelled and deleted ones aside', function () {
        $preform = profitPreform([['total' => '1000', 'source' => 'supplier']]);
        $line = $preform->lines()->sole();
        bought($this, $line, '300');
        bought($this, $line, '150.50');
        ChangeSupplierOrderStatus::cancel(bought($this, $line, '999'), 'Wrong fabric', $this->admin);
        bought($this, $line, '999')->delete();

        $profit = PreformProfit::for($preform->refresh());

        expect($profit['cost'])->toBe(45050)
            ->and($profit['missing'])->toBeFalse();
    });

    test('a supplier line without an order or a price is missing its cost', function (bool $ordered) {
        $preform = profitPreform([['total' => '1000', 'source' => 'supplier']]);

        if ($ordered) {
            bought($this, $preform->lines()->sole(), null);
        }

        expect(PreformProfit::for($preform->refresh())['missing'])->toBeTrue();
    })->with(['not ordered' => [false], 'not priced' => [true]]);

    test('a mixed line adds its own cost to the supplier\'s, and needs both', function () {
        $preform = profitPreform([['total' => '1000', 'source' => 'mixed', 'cost' => '400']]);
        bought($this, $preform->lines()->sole(), '200');

        $profit = PreformProfit::for($preform->refresh());

        expect($profit['cost'])->toBe(60000)->and($profit['missing'])->toBeFalse();

        $preform->lines()->sole()->forceFill(['cost_total' => null])->save();

        expect(PreformProfit::for($preform->refresh())['missing'])->toBeTrue();
    });

    test('a linked supplier line counts whatever the item\'s source', function (?string $price, int $cost, bool $missing) {
        $preform = profitPreform([['total' => '1000', 'cost' => '400']]);
        bought($this, $preform->lines()->sole(), $price);

        $profit = PreformProfit::for($preform->refresh());
        $row = PreformProfits::table(Request::create('/profits'))->rows()->sole();

        expect($profit['cost'])->toBe($cost)
            ->and($profit['lines'][0]['cost'])->toBe($cost)
            ->and($profit['missing'])->toBe($missing)
            ->and($profit['other']['lines'])->toBe([])
            ->and(Money::toCents((string) $row->getAttribute('profit_cost')))->toBe($cost)
            ->and((bool) $row->getAttribute('cost_missing'))->toBe($missing);

        $this->actingAs($this->admin)->get(route('profits.show', $preform))->assertInertia(fn (Assert $page) => $page
            ->where('preform.lines.0.source', 'factory')
            ->where('preform.lines.0.has_supplier_cost', true)
            ->has('preform.lines.0.supplier_orders', 1));
    })->with(['priced' => ['250', 65000, false], 'not priced' => [null, 40000, true]]);

    test('supplier lines linked to no item are the preform\'s other supplier costs', function () {
        $preform = profitPreform([['total' => '1000', 'cost' => '400']], discount: '100');
        $order = unlinked($this, $preform, '150');
        ChangeSupplierOrderStatus::cancel(unlinked($this, $preform, '999'), 'Wrong fabric', $this->admin);
        unlinked($this, $preform, '999')->delete();
        ChangeSupplierOrderStatus::cancel(unlinked($this, $preform, null), 'Not needed', $this->admin);

        $profit = PreformProfit::for($preform);

        expect($profit['cost'])->toBe(55000)
            ->and($profit['profit'])->toBe(35000)
            ->and($profit['lines'][0]['cost'])->toBe(40000)
            ->and($profit['lines'][0]['discount_share'])->toBe(10000)
            ->and($profit['missing'])->toBeFalse();

        $this->actingAs($this->admin)->get(route('profits.show', $preform))->assertInertia(fn (Assert $page) => $page
            ->where('preform.cost', '550.00')
            ->where('preform.profit', '350.00')
            ->where('preform.other_supplier_costs.amount', '150.00')
            ->has('preform.other_supplier_costs.orders', 1)
            ->where('preform.other_supplier_costs.orders.0.order_id', $order->id));

        $this->actingAs($this->admin)->get(route('profits.index'))->assertInertia(fn (Assert $page) => $page
            ->where('profits.data.0.cost', '550.00')
            ->where('profits.data.0.profit', '350.00')
            ->where('summary.cost', '550.00')
            ->where('summary.profit', '350.00')
            ->where('summary.missing', 0));

        $this->actingAs($this->admin)->get(route('print.profits', ['lang' => 'en']))
            ->assertSee('$550.00')
            ->assertSee('$350.00');
    });

    test('an unlinked supplier line without a price marks the preform as missing cost', function () {
        $preform = profitPreform([['total' => '1000', 'cost' => '400']]);
        unlinked($this, $preform, null);

        expect(PreformProfit::for($preform)['missing'])->toBeTrue();

        $this->actingAs($this->admin)->get(route('profits.index', ['filter' => ['missing' => 'only']]))->assertInertia(fn (Assert $page) => $page
            ->where('profits.data.0.id', $preform->id)
            ->where('summary.missing', 1));
        $this->actingAs($this->admin)->get(route('profits.index', ['filter' => ['missing' => 'complete']]))->assertInertia(fn (Assert $page) => $page
            ->has('profits.data', 0));
    });

    test('a linked supplier line is counted once', function () {
        $preform = profitPreform([['total' => '1000', 'source' => 'supplier']]);
        bought($this, $preform->lines()->sole(), '300');

        $profit = PreformProfit::for($preform);
        $row = PreformProfits::table(Request::create('/profits'))->rows()->sole();

        expect($profit['cost'])->toBe(30000)
            ->and($profit['other']['lines'])->toBe([])
            ->and(Money::toCents((string) $row->getAttribute('profit_cost')))->toBe(30000);
    });

    test('the list works out the same figures as the profit page', function () {
        $mixed = profitPreform([['total' => '1000', 'source' => 'mixed', 'cost' => '400'], ['total' => '500', 'cost' => '100']], discount: '75');
        bought($this, $mixed->lines()->firstOrFail(), '200');
        $supplied = profitPreform([['total' => '800', 'source' => 'supplier']]);
        bought($this, $supplied->lines()->sole(), null);
        // A cost left over from before the line went to a supplier doesn't count.
        profitPreform([['total' => '900', 'source' => 'supplier', 'cost' => '50']]);
        $incomplete = profitPreform([['total' => '300', 'cost' => '90']]);
        $incomplete->lines()->sole()->forceFill(['cost_incomplete' => true])->save();
        profitPreform([['total' => '300', 'cost' => '400']]);
        // Factory items with a supplier line left from before: priced and not.
        $switched = profitPreform([['total' => '400', 'cost' => '100'], ['total' => '200', 'cost' => '50']]);
        bought($this, $switched->lines()->firstOrFail(), '60');
        bought($this, $switched->lines()->get()->last(), null);
        // Unlinked supplier lines: priced, unpriced and cancelled.
        unlinked($this, $mixed, '35.25');
        $other = profitPreform([['total' => '600', 'cost' => '200']]);
        unlinked($this, $other, null);
        unlinked($this, $other, '80');
        ChangeSupplierOrderStatus::cancel(unlinked($this, $other, '999'), 'Wrong', $this->admin);

        $rows = PreformProfits::table(Request::create('/profits'))->rows();

        expect($rows)->toHaveCount(7);

        foreach ($rows as $row) {
            $profit = PreformProfit::for($row->fresh());

            expect(Money::toCents((string) $row->getAttribute('profit_cost')))->toBe($profit['cost'])
                ->and((bool) $row->getAttribute('cost_missing'))->toBe($profit['missing']);
        }
    });
});

describe('the list', function () {
    beforeEach(function () {
        $this->rami = Customer::factory()->create(['name' => 'Rami Haddad']);
        $this->full = profitPreform([['total' => '1000', 'cost' => '600']], '100', ['customer_id' => $this->rami->id, 'order_date' => '2026-10-05']);
        $this->missing = profitPreform([['total' => '500']], attributes: ['status' => 'pending', 'order_date' => '2026-11-05']);
        profitPreform([['total' => '700', 'cost' => '100']], attributes: ['status' => 'cancelled']);
        profitPreform([['total' => '700', 'cost' => '100']])->delete();
    });

    test('totals cover every preform that is neither cancelled nor deleted', function () {
        $this->actingAs($this->admin)->get(route('profits.index'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('profits/index')
            ->has('profits.data', 2)
            ->where('summary.count', 2)
            ->where('summary.missing', 1)
            ->where('summary.sales', '1400.00')
            ->where('summary.cost', '600.00')
            ->where('summary.profit', '800.00')
            ->where('summary.percent', 57.1));
    });

    test('filters and search narrow the rows and their totals', function (Closure $query, string $expected) {
        $preform = $expected === 'full' ? $this->full : $this->missing;

        $this->actingAs($this->admin)->get(route('profits.index', $query($this)))->assertInertia(fn (Assert $page) => $page
            ->has('profits.data', 1)
            ->where('profits.data.0.id', $preform->id)
            ->where('summary.count', 1)
            ->where('summary.sales', $expected === 'full' ? '900.00' : '500.00'));
    })->with([
        'missing cost' => [fn () => ['filter' => ['missing' => 'only']], 'missing'],
        'complete cost' => [fn () => ['filter' => ['missing' => 'complete']], 'full'],
        'status' => [fn () => ['filter' => ['status' => 'pending']], 'missing'],
        'seller' => [fn (object $test) => ['filter' => ['seller' => $test->full->seller_id]], 'full'],
        'order date' => [fn () => ['filter' => ['from' => '2026-11-01']], 'missing'],
        'customer' => [fn () => ['search' => 'haddad rami'], 'full'],
    ]);
});

describe('who may see it', function () {
    test('only the administrator by default', function (RoleName $role) {
        $preform = profitPreform([['total' => '100', 'cost' => '50']]);
        $user = User::factory()->withRole($role)->create();

        $this->actingAs($user)->get(route('profits.index'))->assertForbidden();
        $this->actingAs($user)->get(route('profits.show', $preform))->assertForbidden();
        $this->actingAs($user)->get(route('print.profits'))->assertForbidden();
    })->with([RoleName::Sales, RoleName::Accounting, RoleName::Factory]);

    test('accounting sees it once granted, but cannot change costs', function () {
        $preform = profitPreform([['total' => '100', 'cost' => '50']]);
        $accounting = User::factory()->withRole(RoleName::Accounting)->create();
        $accounting->givePermissionTo('profits.view');

        $this->actingAs($accounting)->get(route('profits.index'))->assertOk();
        $this->actingAs($accounting)->get(route('profits.show', $preform))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('profits/show')
            ->where('preform.profit', '50.00')
            ->where('can_edit_cost', false));
    });

    test('a cancelled preform has no profit page', function () {
        $preform = profitPreform([['total' => '100']], attributes: ['status' => 'cancelled']);

        $this->actingAs($this->admin)->get(route('profits.show', $preform))->assertNotFound();
    });
});

test('the print lists what the filters select, with their totals', function () {
    profitPreform([['total' => '1234', 'cost' => '1000']]);
    $other = profitPreform([['total' => '777']], attributes: ['status' => 'pending']);

    $this->actingAs($this->admin)->get(route('print.profits', ['lang' => 'en', 'filter' => ['status' => 'active']]))
        ->assertOk()
        ->assertSee('$1,234.00')
        ->assertSee('$234.00')
        ->assertDontSee($other->customer->name);

    fakePdfRenderer();

    $this->actingAs($this->admin)->get(route('print.profits', ['format' => 'pdf']))
        ->assertOk()
        ->assertHeader('content-type', 'application/pdf')
        ->assertHeader('content-disposition', 'inline; filename=profits-'.today()->toDateString().'.pdf');
});
