<?php

use App\Enums\RoleName;
use App\Models\Preform;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    // A Tuesday.
    $this->travelTo('2026-11-10 09:00:00');
});

function whUser(RoleName $role = RoleName::Sales): User
{
    return User::factory()->withRole($role)->create();
}

/**
 * @param  array<string, mixed>  $attributes
 */
function whPreform(string $delivery = '2026-11-14', ?string $receivedOn = null, array $attributes = []): Preform
{
    return Preform::factory()->create([
        'order_date' => '2026-11-01',
        'delivery_date' => $delivery,
        'warehouse_received_on' => $receivedOn,
        ...$attributes,
    ]);
}

describe('recording the receipt', function () {
    test('sales records that the goods arrived, with a date and a note, and it is logged', function () {
        $sales = whUser();
        $preform = whPreform();

        $this->actingAs($sales)
            ->post(route('warehouse.receipt.store', $preform), ['received_on' => '2026-11-09', 'note' => 'One cushion missing'])
            ->assertSessionHasNoErrors()
            ->assertInertiaFlash('toast.message', __('warehouse.toasts.received', ['number' => $preform->displayNumber()]));

        $preform->refresh();

        expect($preform->warehouse_received_on->toDateString())->toBe('2026-11-09')
            ->and($preform->warehouse_note)->toBe('One cushion missing')
            ->and($preform->warehouse_received_by)->toBe($sales->id)
            ->and($preform->isInWarehouse())->toBeTrue();

        $entry = Activity::query()->where('event', 'warehouse_received')->sole();

        expect($entry->subject_id)->toBe($preform->id)
            ->and($entry->causer_id)->toBe($sales->id)
            ->and($entry->properties['note'])->toBe('One cushion missing')
            ->and($entry->attribute_changes['attributes']['warehouse_received_on'])->toBe('2026-11-09');
    });

    test('the toast offers Undo, which puts the order back to "not received yet" and logs it', function () {
        $sales = whUser();
        $preform = whPreform(receivedOn: '2026-11-09', attributes: ['warehouse_note' => 'Boxed']);

        $this->actingAs($sales)
            ->post(route('warehouse.receipt.store', $preform), ['received_on' => '2026-11-10'])
            ->assertInertiaFlash('toast.action.method', 'delete')
            ->assertInertiaFlash('toast.action.url', route('warehouse.receipt.undo', $preform, absolute: false));

        $this->actingAs($sales)->delete(route('warehouse.receipt.undo', $preform))->assertSessionHasNoErrors();

        $preform->refresh();

        expect($preform->warehouse_received_on)->toBeNull()
            ->and($preform->warehouse_note)->toBeNull()
            ->and($preform->warehouse_received_by)->toBeNull();

        $undone = Activity::query()->where('event', 'warehouse_receipt_undone')->sole();

        expect($undone->attribute_changes['old']['warehouse_received_on'])->toBe('2026-11-10')
            ->and($undone->causer_id)->toBe($sales->id);
    });

    test('recording it again changes the date and note, as its own log entry', function () {
        $preform = whPreform(receivedOn: '2026-11-08', attributes: ['warehouse_note' => 'Old']);

        $this->actingAs(whUser())
            ->post(route('warehouse.receipt.store', $preform), ['received_on' => '2026-11-09', 'note' => 'New'])
            ->assertSessionHasNoErrors();

        expect($preform->refresh()->warehouse_received_on->toDateString())->toBe('2026-11-09')
            ->and($preform->warehouse_note)->toBe('New');

        $entry = Activity::query()->where('event', 'warehouse_receipt_updated')->sole();

        expect($entry->attribute_changes['old']['warehouse_received_on'])->toBe('2026-11-08');
    });

    test('needs a date that is not in the future and not before the order date', function (string $date, string $message) {
        $preform = whPreform();

        $this->actingAs(whUser())
            ->post(route('warehouse.receipt.store', $preform), ['received_on' => $date])
            ->assertSessionHasErrors('received_on');

        expect($preform->refresh()->isInWarehouse())->toBeFalse();
    })->with([
        'tomorrow' => ['2026-11-11', 'future'],
        'before the order date' => ['2026-10-31', 'before ordered'],
        'not a date' => ['soon', 'format'],
    ]);

    test('only an active preform can receive goods', function (Closure $make) {
        $preform = $make();

        $this->actingAs(whUser())
            ->post(route('warehouse.receipt.store', $preform), ['received_on' => '2026-11-09'])
            ->assertSessionHasErrors(['received_on' => __('warehouse.errors.not_receivable')]);

        expect($preform->refresh()->isInWarehouse())->toBeFalse();
    })->with([
        'pending' => [fn () => Preform::factory()->pending()->create(['order_date' => '2026-11-01'])],
        'archived' => [fn () => Preform::factory()->archived()->create(['order_date' => '2026-11-01'])],
        'cancelled' => [fn () => Preform::factory()->cancelled()->create(['order_date' => '2026-11-01'])],
    ]);

    test('undoing a receipt that was never recorded is refused', function () {
        $preform = whPreform();

        $this->actingAs(whUser())
            ->delete(route('warehouse.receipt.undo', $preform))
            ->assertSessionHasErrors(['received_on' => __('warehouse.errors.not_in_warehouse')]);
    });

    test('a deleted preform can not be received', function () {
        $preform = whPreform();
        $preform->delete();

        $this->actingAs(whUser())
            ->post(route('warehouse.receipt.store', $preform), ['received_on' => '2026-11-09'])
            ->assertNotFound();
    });

    test('needs warehouse.update: accounting and the factory may only look', function (RoleName $role) {
        $preform = whPreform();

        $this->actingAs(whUser($role))
            ->post(route('warehouse.receipt.store', $preform), ['received_on' => '2026-11-09'])
            ->assertForbidden();
        $this->actingAs(whUser($role))
            ->delete(route('warehouse.receipt.undo', whPreform(receivedOn: '2026-11-09')))
            ->assertForbidden();
    })->with([RoleName::Accounting, RoleName::Factory]);

    test('a sales user without preforms.update can still record it (no permission on the preform needed)', function () {
        $sales = whUser();
        $sales->syncPermissions(['warehouse.view', 'warehouse.update']);

        $this->actingAs($sales)
            ->post(route('warehouse.receipt.store', whPreform()), ['received_on' => '2026-11-09'])
            ->assertSessionHasNoErrors();
    });
});

describe('the customer orders list', function () {
    test('shows the orders in the warehouse by default, soonest delivery first', function () {
        $later = whPreform('2026-11-20', '2026-11-09');
        $sooner = whPreform('2026-11-12', '2026-11-08');
        whPreform('2026-11-11');
        Preform::factory()->pending()->create(['order_date' => '2026-11-01', 'warehouse_received_on' => '2026-11-08']);
        Preform::factory()->archived()->create(['order_date' => '2026-11-01', 'warehouse_received_on' => '2026-11-08']);
        Preform::factory()->cancelled()->create(['order_date' => '2026-11-01', 'warehouse_received_on' => '2026-11-08']);

        $this->actingAs(whUser())
            ->get(route('warehouse.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('warehouse/index')
                ->where('table.filters.stage', 'in_warehouse')
                ->has('orders.data', 2)
                ->where('orders.data.0.id', $sooner->id)
                ->where('orders.data.1.id', $later->id)
                ->where('orders.data.0.in_warehouse', true)
                ->where('orders.data.0.received_on', '2026-11-08'));
    });

    test('"not received yet" shows active orders still missing, soonest delivery first, late ones flagged', function () {
        $late = whPreform('2026-11-05');
        $soon = whPreform('2026-11-12');
        $far = whPreform('2026-12-20');
        whPreform('2026-11-08', '2026-11-07');

        $this->actingAs(whUser())
            ->get(route('warehouse.index', ['filter' => ['stage' => 'waiting']]))
            ->assertInertia(fn (Assert $page) => $page
                ->has('orders.data', 3)
                ->where('orders.data.0.id', $late->id)
                ->where('orders.data.0.overdue', true)
                ->where('orders.data.0.in_warehouse', false)
                ->where('orders.data.1.id', $soon->id)
                ->where('orders.data.1.overdue', false)
                ->where('orders.data.2.id', $far->id)
                ->where('summary.in_warehouse', 1)
                ->where('summary.count', 3)
                ->where('summary.late', 1));
    });

    test('"all" lists every active order with its stage', function () {
        whPreform('2026-11-12');
        whPreform('2026-11-13', '2026-11-09');
        Preform::factory()->pending()->create();

        $this->actingAs(whUser())
            ->get(route('warehouse.index', ['filter' => ['stage' => 'all']]))
            ->assertInertia(fn (Assert $page) => $page->has('orders.data', 2));
    });

    test('searches by preform number, customer name or phone, and filters by delivery dates', function () {
        $match = whPreform('2026-11-12', '2026-11-09');
        $other = whPreform('2026-11-25', '2026-11-09');
        $match->customer->update(['name' => 'Rima Haddad']);

        $this->actingAs(whUser())
            ->get(route('warehouse.index', ['search' => 'Rima']))
            ->assertInertia(fn (Assert $page) => $page->has('orders.data', 1)->where('orders.data.0.id', $match->id));

        $this->actingAs(whUser())
            ->get(route('warehouse.index', ['search' => (string) $other->number]))
            ->assertInertia(fn (Assert $page) => $page->has('orders.data', 1)->where('orders.data.0.id', $other->id));

        $this->actingAs(whUser())
            ->get(route('warehouse.index', ['filter' => ['delivery_from' => '2026-11-20', 'delivery_to' => '2026-11-30']]))
            ->assertInertia(fn (Assert $page) => $page->has('orders.data', 1)->where('orders.data.0.id', $other->id));
    });

    test('sends the factory only names, goods and dates: no prices, payments or phones', function () {
        whPreform('2026-11-12', '2026-11-09');

        $this->actingAs(whUser(RoleName::Factory))
            ->get(route('warehouse.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('orders.data.0', fn (Assert $order) => $order
                    ->hasAll(['id', 'number', 'customer_name', 'area', 'order_date', 'delivery_date', 'lines', 'in_warehouse', 'received_on', 'received_by', 'note', 'overdue'])
                    ->missingAll(['total', 'subtotal', 'paid', 'remaining', 'phone', 'seller'])));
    });

    test('accounting and the factory can open it; users without warehouse.view can not', function () {
        $this->actingAs(whUser(RoleName::Accounting))->get(route('warehouse.index'))->assertOk();
        $this->actingAs(whUser(RoleName::Factory))->get(route('warehouse.index'))->assertOk();
        $this->actingAs(User::factory()->create())->get(route('warehouse.index'))->assertForbidden();
    });
});

describe('where else the receipt shows', function () {
    test('the delivery schedule marks deliveries whose goods are in the warehouse', function () {
        $in = whPreform('2026-11-12', '2026-11-09');
        $out = whPreform('2026-11-12');

        $this->actingAs(whUser())
            ->get(route('deliveries.index', ['date' => '2026-11-12']))
            ->assertInertia(fn (Assert $page) => $page
                ->where('days.0.deliveries', fn ($deliveries) => collect($deliveries)->firstWhere('id', $in->id)['in_warehouse'] === true
                    && collect($deliveries)->firstWhere('id', $out->id)['in_warehouse'] === false));
    });

    test('the preform page carries the receipt, and who recorded it', function () {
        $sales = whUser();
        $preform = whPreform('2026-11-12', '2026-11-09', ['warehouse_note' => 'Boxed', 'warehouse_received_by' => $sales->id]);

        $this->actingAs($sales)
            ->get(route('preforms.show', $preform))
            ->assertInertia(fn (Assert $page) => $page
                ->where('preform.warehouse_received_on', '2026-11-09')
                ->where('preform.warehouse_note', 'Boxed')
                ->where('preform.warehouse_received_by.id', $sales->id));
    });

    test('the receipt appears in the preform\'s activity', function () {
        $sales = whUser();
        $preform = whPreform();

        $this->actingAs($sales)->post(route('warehouse.receipt.store', $preform), ['received_on' => '2026-11-09', 'note' => 'Boxed']);

        $this->actingAs($sales)
            ->get(route('preforms.show', $preform))
            ->assertOk();

        $this->actingAs($sales)
            ->get(route('preforms.show', $preform), ['X-Inertia' => 'true', 'X-Inertia-Partial-Component' => 'preforms/show', 'X-Inertia-Partial-Data' => 'activity', 'X-Inertia-Version' => inertia()->getVersion()])
            ->assertJsonPath('props.activity.0.event', 'warehouse_received');
    });
});
