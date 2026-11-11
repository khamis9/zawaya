<?php

use App\Actions\SupplierOrders\SaveSupplierOrder;
use App\Enums\RoleName;
use App\Enums\SupplierOrderStatus;
use App\Models\Customer;
use App\Models\Preform;
use App\Models\Supplier;
use App\Models\SupplierOrder;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->travelTo('2026-11-10 09:00:00');
});

function soUser(RoleName $role = RoleName::Accounting): User
{
    return User::factory()->withRole($role)->create();
}

/**
 * The form's payload for a new order: 2 × $150.50 and 3 × $10 (total $331.00).
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function soPayload(Supplier $supplier, array $overrides = []): array
{
    return [
        'supplier_id' => $supplier->id,
        'customer_id' => null,
        'preform_id' => null,
        'ordered_on' => '2026-11-09',
        'expected_on' => '2026-11-20',
        'voucher_number' => 'V-77',
        'notes' => 'Colour: walnut',
        'lines' => [
            ['id' => null, 'description' => 'Marble top', 'quantity' => 2, 'unit_price' => '150.50'],
            ['id' => null, 'description' => 'Brass legs', 'quantity' => 3, 'unit_price' => '10'],
        ],
        ...$overrides,
    ];
}

/**
 * Place an order through the real action.
 *
 * @param  array<string, mixed>  $attributes
 */
function soPlace(Supplier $supplier, string $unitPrice = '100.00', int $quantity = 1, array $attributes = []): SupplierOrder
{
    return SaveSupplierOrder::handle(
        null,
        [
            'supplier_id' => $supplier->id,
            'customer_id' => null,
            'preform_id' => null,
            'ordered_on' => '2026-11-09',
            'expected_on' => null,
            'voucher_number' => null,
            'notes' => null,
            ...$attributes,
        ],
        [['id' => null, 'description' => 'Fabric roll', 'quantity' => $quantity, 'unit_price' => $unitPrice]],
        soUser(),
    );
}

describe('placing an order', function () {
    test('line and order totals are worked out on the server', function () {
        $supplier = Supplier::factory()->create();

        $this->actingAs(soUser())
            ->post(route('supplier-orders.store'), soPayload($supplier, ['total' => '1.00', 'lines' => [
                ['id' => null, 'description' => 'Marble top', 'quantity' => 2, 'unit_price' => '150.50', 'line_total' => '1.00'],
                ['id' => null, 'description' => 'Brass legs', 'quantity' => 3, 'unit_price' => '10'],
            ]]))
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $order = SupplierOrder::query()->with('lines')->sole();

        expect($order->total)->toBe('331.00')
            ->and($order->status)->toBe(SupplierOrderStatus::Ordered)
            ->and($order->voucher_number)->toBe('V-77')
            ->and($order->lines->pluck('line_total')->all())->toBe(['301.00', '30.00'])
            ->and($order->lines->pluck('unit_price')->all())->toBe(['150.50', '10.00']);
    });

    test('an order for a preform takes that preform\'s customer', function () {
        $supplier = Supplier::factory()->create();
        $preform = Preform::factory()->create();
        $other = Customer::factory()->create();

        $this->actingAs(soUser())
            ->post(route('supplier-orders.store'), soPayload($supplier, ['preform_id' => $preform->id, 'customer_id' => $other->id]))
            ->assertSessionHasNoErrors();

        expect(SupplierOrder::query()->sole())
            ->preform_id->toBe($preform->id)
            ->customer_id->toBe($preform->customer_id);
    });

    test('needs an active supplier and at least one line', function () {
        $inactive = Supplier::factory()->inactive()->create();

        $this->actingAs(soUser())
            ->post(route('supplier-orders.store'), soPayload($inactive, ['lines' => []]))
            ->assertSessionHasErrors(['supplier_id', 'lines']);

        expect(SupplierOrder::query()->count())->toBe(0);
    });

    test('the expected date cannot be before the order date', function () {
        $supplier = Supplier::factory()->create();

        $this->actingAs(soUser())
            ->post(route('supplier-orders.store'), soPayload($supplier, ['ordered_on' => '2026-11-09', 'expected_on' => '2026-11-01']))
            ->assertSessionHasErrors('expected_on');
    });

    test('editing recalculates the total and writes one activity entry with the line changes', function () {
        $supplier = Supplier::factory()->create();
        $order = soPlace($supplier, '100.00', 2);
        $lineId = $order->lines->sole()->id;

        $this->actingAs(soUser())
            ->put(route('supplier-orders.update', $order), soPayload($supplier, ['lines' => [
                ['id' => $lineId, 'description' => 'Fabric roll', 'quantity' => 3, 'unit_price' => '100.00'],
                ['id' => null, 'description' => 'Thread', 'quantity' => 1, 'unit_price' => '5.00'],
            ]]))
            ->assertSessionHasNoErrors();

        expect($order->fresh()->total)->toBe('305.00');

        $entry = Activity::query()->where('event', 'updated')->where('subject_type', $order->getMorphClass())->sole();

        expect($entry->attribute_changes['attributes'])->toHaveKeys(['total', 'lines'])
            ->and($entry->attribute_changes['old']['total'])->toBe('200.00');
    });

    test('lines of another order cannot be edited through this one', function () {
        $supplier = Supplier::factory()->create();
        $order = soPlace($supplier);
        $foreign = soPlace($supplier)->lines->sole();

        $this->actingAs(soUser())
            ->put(route('supplier-orders.update', $order), soPayload($supplier, ['lines' => [
                ['id' => $foreign->id, 'description' => 'Hijacked', 'quantity' => 1, 'unit_price' => '1.00'],
            ]]))
            ->assertSessionHasErrors('lines.0.id');
    });
});

describe('the status flow', function () {
    test('an order is received on a date, and the receipt can be undone', function () {
        $order = soPlace(Supplier::factory()->create());

        $this->actingAs(soUser())
            ->post(route('supplier-orders.received', $order), ['received_on' => '2026-11-10'])
            ->assertSessionHasNoErrors();

        expect($order->fresh())->status->toBe(SupplierOrderStatus::Received)
            ->and($order->fresh()->received_on->toDateString())->toBe('2026-11-10');

        $this->actingAs(soUser())->post(route('supplier-orders.reopen', $order))->assertSessionHasNoErrors();

        expect($order->fresh())->status->toBe(SupplierOrderStatus::Ordered)
            ->received_on->toBeNull();

        expect(Activity::query()->whereIn('event', ['received', 'receipt_undone'])->count())->toBe(2);
    });

    test('goods cannot arrive before the order, or in the future', function () {
        $order = soPlace(Supplier::factory()->create());

        $this->actingAs(soUser())->post(route('supplier-orders.received', $order), ['received_on' => '2026-11-01'])
            ->assertSessionHasErrors('received_on');
        $this->actingAs(soUser())->post(route('supplier-orders.received', $order), ['received_on' => '2026-11-30'])
            ->assertSessionHasErrors('received_on');

        expect($order->fresh()->isOrdered())->toBeTrue();
    });

    test('cancelling needs a reason, keeps it, and is final', function () {
        $order = soPlace(Supplier::factory()->create());

        $this->actingAs(soUser())->post(route('supplier-orders.cancel', $order), ['reason' => ''])
            ->assertSessionHasErrors('reason');

        $this->actingAs(soUser())->post(route('supplier-orders.cancel', $order), ['reason' => 'Supplier ran out'])
            ->assertSessionHasNoErrors();

        $order->refresh();

        expect($order->status)->toBe(SupplierOrderStatus::Cancelled)
            ->and($order->cancel_reason)->toBe('Supplier ran out')
            ->and($order->cancelled_by)->not->toBeNull();

        // Neither received, reopened nor edited afterwards.
        $this->actingAs(soUser())->post(route('supplier-orders.received', $order), ['received_on' => '2026-11-10'])
            ->assertSessionHasErrors('status');
        $this->actingAs(soUser())->post(route('supplier-orders.reopen', $order))->assertSessionHasErrors('status');
        $this->actingAs(soUser())->put(route('supplier-orders.update', $order), soPayload($order->supplier, ['voucher_number' => 'CHANGED']));

        expect($order->fresh()->voucher_number)->toBeNull()
            ->and($order->fresh()->status)->toBe(SupplierOrderStatus::Cancelled);
    });

    test('a received order cannot be edited, cancelled or deleted', function () {
        $order = soPlace(Supplier::factory()->create());
        $this->actingAs(soUser())->post(route('supplier-orders.received', $order), ['received_on' => '2026-11-10']);

        $this->actingAs(soUser())->put(route('supplier-orders.update', $order), soPayload($order->supplier, ['voucher_number' => 'CHANGED']));
        $this->actingAs(soUser())->post(route('supplier-orders.cancel', $order), ['reason' => 'Oops'])->assertSessionHasErrors('status');
        $this->actingAs(soUser(RoleName::Admin))->delete(route('supplier-orders.destroy', $order))->assertSessionHasErrors('status');

        expect($order->fresh())->voucher_number->toBeNull()
            ->status->toBe(SupplierOrderStatus::Received)
            ->deleted_at->toBeNull();
    });

    test('deleting hides an order, restoring brings it back; nothing is purged', function () {
        $order = soPlace(Supplier::factory()->create());
        $admin = soUser(RoleName::Admin);

        $this->actingAs($admin)->delete(route('supplier-orders.destroy', $order))->assertRedirect(route('supplier-orders.index'));

        expect(SupplierOrder::query()->find($order->id))->toBeNull()
            ->and(SupplierOrder::withTrashed()->count())->toBe(1);

        $this->actingAs($admin)->get(route('supplier-orders.index', ['filter' => ['status' => 'all']]))
            ->assertInertia(fn (Assert $page) => $page->has('orders.data', 0));
        $this->actingAs($admin)->get(route('supplier-orders.index', ['filter' => ['status' => 'deleted']]))
            ->assertInertia(fn (Assert $page) => $page->has('orders.data', 1));

        $this->actingAs($admin)->put(route('supplier-orders.restore', $order->id))->assertSessionHasNoErrors();

        expect(SupplierOrder::query()->count())->toBe(1);
        expect(Route::has('supplier-orders.force-delete'))->toBeFalse();
    });
});

describe('the list', function () {
    test('shows orders waiting for goods by default, and filters by status, supplier and dates', function () {
        $a = Supplier::factory()->create(['name' => 'Aleppo Fabrics']);
        $b = Supplier::factory()->create(['name' => 'Byblos Metal']);
        $waiting = soPlace($a, attributes: ['ordered_on' => '2026-11-01']);
        $received = soPlace($b, attributes: ['ordered_on' => '2026-11-05']);
        $this->actingAs(soUser())->post(route('supplier-orders.received', $received), ['received_on' => '2026-11-08']);

        $ids = fn (array $query): array => collect(
            $this->actingAs(soUser())->get(route('supplier-orders.index', $query))->viewData('page')['props']['orders']['data'],
        )->pluck('id')->sort()->values()->all();

        expect($ids([]))->toBe([$waiting->id])
            ->and($ids(['filter' => ['status' => 'received']]))->toBe([$received->id])
            ->and($ids(['filter' => ['status' => 'all']]))->toBe([$waiting->id, $received->id])
            ->and($ids(['filter' => ['status' => 'all', 'supplier' => $b->id]]))->toBe([$received->id])
            ->and($ids(['filter' => ['status' => 'all', 'from' => '2026-11-03']]))->toBe([$received->id])
            ->and($ids(['filter' => ['status' => 'all', 'to' => '2026-11-03']]))->toBe([$waiting->id]);
    });

    test('searches by supplier, customer and voucher number', function () {
        $customer = Customer::factory()->create(['name' => 'Rima Haddad']);
        $a = soPlace(Supplier::factory()->create(['name' => 'Aleppo Fabrics']), attributes: ['customer_id' => $customer->id, 'voucher_number' => 'BN-4471']);
        $b = soPlace(Supplier::factory()->create(['name' => 'Byblos Metal']));

        $found = fn (string $term): array => collect(
            $this->actingAs(soUser())->get(route('supplier-orders.index', ['search' => $term]))->viewData('page')['props']['orders']['data'],
        )->pluck('id')->all();

        expect($found('aleppo'))->toBe([$a->id])
            ->and($found('Rima'))->toBe([$a->id])
            ->and($found('4471'))->toBe([$a->id])
            ->and($found('byblos'))->toBe([$b->id]);
    });
});

describe('what sales sees on a preform', function () {
    test('status, supplier and dates, never prices', function () {
        $preform = Preform::factory()->create();
        $order = soPlace(Supplier::factory()->create(['name' => 'Aleppo Fabrics']), '150.50', 2, [
            'preform_id' => $preform->id,
            'expected_on' => '2026-11-20',
            'voucher_number' => 'SECRET-9',
            'notes' => 'internal note',
        ]);

        $page = $this->actingAs(soUser(RoleName::Sales))->get(route('preforms.show', $preform));

        $page->assertOk()->assertInertia(fn (Assert $page) => $page
            ->loadDeferredProps(fn (Assert $reload) => $reload
                ->where('supplier_orders.0.id', $order->id)
                ->where('supplier_orders.0.supplier', 'Aleppo Fabrics')
                ->where('supplier_orders.0.status', 'ordered')
                ->where('supplier_orders.0.expected_on', '2026-11-20')
                ->where('supplier_orders.0.items', ['2 × Fabric roll'])
                ->missing('supplier_orders.0.total')
                ->missing('supplier_orders.0.voucher_number')
                ->missing('supplier_orders.0.notes')
                ->missing('supplier_orders.0.lines')));

        $json = $this->actingAs(soUser(RoleName::Sales))
            ->get(route('preforms.show', $preform), ['X-Inertia' => 'true', 'X-Inertia-Partial-Component' => 'preforms/show', 'X-Inertia-Partial-Data' => 'supplier_orders', 'X-Inertia-Version' => '']);

        expect($json->getContent())->not->toContain('301.00')->not->toContain('150.50')->not->toContain('SECRET-9')->not->toContain('internal note');
    });
});

describe('permissions', function () {
    test('sales and the factory are locked out of every supplier order route', function (RoleName $role) {
        $order = soPlace(Supplier::factory()->create());
        $user = soUser($role);

        $this->actingAs($user)->get(route('supplier-orders.index'))->assertForbidden();
        $this->actingAs($user)->get(route('supplier-orders.show', $order))->assertForbidden();
        $this->actingAs($user)->post(route('supplier-orders.store'), soPayload($order->supplier))->assertForbidden();
        $this->actingAs($user)->put(route('supplier-orders.update', $order), soPayload($order->supplier))->assertForbidden();
        $this->actingAs($user)->post(route('supplier-orders.received', $order), ['received_on' => '2026-11-10'])->assertForbidden();
        $this->actingAs($user)->post(route('supplier-orders.cancel', $order), ['reason' => 'x'])->assertForbidden();
        $this->actingAs($user)->post(route('supplier-payments.store', $order->supplier), ['amount' => '1.00'])->assertForbidden();
        $this->actingAs($user)->get(route('suppliers.search'))->assertForbidden();
    })->with([RoleName::Sales, RoleName::Factory]);

    test('accounting records and updates but cannot delete; admin can', function () {
        $order = soPlace(Supplier::factory()->create());

        $this->actingAs(soUser())->delete(route('supplier-orders.destroy', $order))->assertForbidden();
        $this->actingAs(soUser(RoleName::Admin))->delete(route('supplier-orders.destroy', $order))->assertRedirect();
    });

    test('a deleted order is only visible to those who may delete', function () {
        $order = soPlace(Supplier::factory()->create());
        $this->actingAs(soUser(RoleName::Admin))->delete(route('supplier-orders.destroy', $order));

        $this->actingAs(soUser())->get(route('supplier-orders.show', $order->id))->assertNotFound();
        $this->actingAs(soUser(RoleName::Admin))->get(route('supplier-orders.show', $order->id))->assertOk();
    });

    test('the supplier picker lists active suppliers only; the preform picker finds a preform by number', function () {
        Supplier::factory()->create(['name' => 'Aleppo Fabrics']);
        Supplier::factory()->inactive()->create(['name' => 'Aleppo Retired']);
        $preform = Preform::factory()->create();

        $names = collect($this->actingAs(soUser())->getJson(route('suppliers.search', ['q' => 'aleppo']))->json())->pluck('name')->all();
        $preforms = $this->actingAs(soUser())->getJson(route('preforms.search', ['q' => '#'.$preform->number]))->json();

        expect($names)->toBe(['Aleppo Fabrics'])
            ->and($preforms[0]['id'])->toBe($preform->id)
            ->and($preforms[0]['customer_name'])->toBe($preform->customer->name);
    });
});
