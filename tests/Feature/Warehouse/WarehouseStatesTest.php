<?php

use App\Actions\Payments\DeliverPreform;
use App\Enums\RoleName;
use App\Enums\WarehouseState;
use App\Models\Preform;
use App\Models\ProductionOrder;
use App\Models\SupplierOrder;
use App\Models\User;
use App\Support\WarehouseStates;
use Database\Seeders\RolesAndPermissionsSeeder;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    // A Tuesday.
    $this->travelTo('2026-11-10 09:00:00');
});

function wsUser(RoleName $role = RoleName::Sales): User
{
    return User::factory()->withRole($role)->create();
}

function wsPreform(array $attributes = []): Preform
{
    return Preform::factory()->create([
        'order_date' => '2026-11-01',
        'delivery_date' => '2026-11-14',
        ...$attributes,
    ]);
}

function wsProduction(Preform $preform, string $state = 'sent'): ProductionOrder
{
    $factory = ProductionOrder::factory()->state(['preform_id' => $preform->id]);

    return match ($state) {
        'draft' => $factory->create(),
        'arrived' => $factory->arrived('2026-11-08')->create(),
        'cancelled' => $factory->sent()->cancelled()->create(),
        default => $factory->sent()->create(),
    };
}

function wsSupplier(Preform $preform, string $state = 'ordered'): SupplierOrder
{
    $factory = SupplierOrder::factory()->state(['preform_id' => $preform->id]);

    return match ($state) {
        'received' => $factory->received('2026-11-08')->create(),
        'cancelled' => $factory->cancelled()->create(),
        default => $factory->create(),
    };
}

describe('a production order in the warehouse', function () {
    test('arrives, is delivered to the customer, and each step undoes one step, all logged', function () {
        $sales = wsUser();
        $order = wsProduction(wsPreform());

        $this->actingAs($sales)
            ->post(route('warehouse.production-orders.change', [$order, 'arrive']), ['date' => '2026-11-09', 'note' => 'Shelf 3'])
            ->assertSessionHasNoErrors()
            ->assertInertiaFlash('toast.action.method', 'delete')
            ->assertInertiaFlash('toast.action.url', route('warehouse.production-orders.undo', $order, absolute: false));

        $order->refresh();

        expect($order->warehouse_state)->toBe(WarehouseState::Arrived)
            ->and($order->warehouse_arrived_on->toDateString())->toBe('2026-11-09')
            ->and($order->warehouse_arrived_by)->toBe($sales->id)
            ->and($order->warehouse_note)->toBe('Shelf 3');

        $this->actingAs($sales)
            ->post(route('warehouse.production-orders.change', [$order, 'deliver']), ['date' => '2026-11-10'])
            ->assertSessionHasNoErrors();

        expect($order->refresh()->warehouse_state)->toBe(WarehouseState::Delivered)
            ->and($order->warehouse_delivered_on->toDateString())->toBe('2026-11-10')
            ->and($order->warehouse_delivered_by)->toBe($sales->id);

        // Undo goes one step back: delivered, then arrived.
        $this->actingAs($sales)->delete(route('warehouse.production-orders.undo', $order))->assertSessionHasNoErrors();
        expect($order->refresh()->warehouse_state)->toBe(WarehouseState::Arrived)
            ->and($order->warehouse_delivered_on)->toBeNull()
            ->and($order->warehouse_arrived_on->toDateString())->toBe('2026-11-09');

        $this->actingAs($sales)->delete(route('warehouse.production-orders.undo', $order))->assertSessionHasNoErrors();
        expect($order->refresh()->warehouse_state)->toBe(WarehouseState::Waiting)
            ->and($order->warehouse_arrived_on)->toBeNull()
            ->and($order->warehouse_note)->toBeNull();

        expect(Activity::query()->where('subject_type', $order->getMorphClass())->where('event', '!=', 'created')->pluck('event')->sort()->values()->all())
            ->toBe(['warehouse_arrival_undone', 'warehouse_arrived', 'warehouse_delivered', 'warehouse_delivery_undone']);
    });

    test('can be delivered directly, and that undoes back to waiting', function () {
        $sales = wsUser();
        $order = wsProduction(wsPreform());

        $this->actingAs($sales)
            ->post(route('warehouse.production-orders.change', [$order, 'deliver-directly']), ['date' => '2026-11-10'])
            ->assertSessionHasNoErrors();

        expect($order->refresh()->warehouse_state)->toBe(WarehouseState::DeliveredDirectly)
            ->and($order->warehouse_delivered_on->toDateString())->toBe('2026-11-10');

        $this->actingAs($sales)->delete(route('warehouse.production-orders.undo', $order))->assertSessionHasNoErrors();

        expect($order->refresh()->warehouse_state)->toBe(WarehouseState::Waiting)
            ->and($order->warehouse_delivered_on)->toBeNull();

        expect(Activity::query()->where('event', 'delivered_directly_undone')->exists())->toBeTrue();
    });

    test('a past date is fine, the future is refused', function () {
        $order = wsProduction(wsPreform());

        $this->actingAs(wsUser())
            ->post(route('warehouse.production-orders.change', [$order, 'arrive']), ['date' => '2026-11-11'])
            ->assertSessionHasErrors('date');

        $this->actingAs(wsUser())
            ->post(route('warehouse.production-orders.change', [$order, 'arrive']), ['date' => '2026-10-01'])
            ->assertSessionHasNoErrors();

        expect($order->refresh()->warehouse_arrived_on->toDateString())->toBe('2026-10-01');
    });

    test('a delivery can not be dated before the arrival', function () {
        $order = wsProduction(wsPreform(), 'arrived');

        $this->actingAs(wsUser())
            ->post(route('warehouse.production-orders.change', [$order, 'deliver']), ['date' => '2026-11-07'])
            ->assertSessionHasErrors(['date' => __('warehouse.errors.delivered_before_arrived')]);

        expect($order->refresh()->warehouse_state)->toBe(WarehouseState::Arrived);
    });

    test('steps out of order are refused', function () {
        $waiting = wsProduction(wsPreform());
        $arrived = wsProduction(wsPreform(), 'arrived');

        $this->actingAs(wsUser())->post(route('warehouse.production-orders.change', [$waiting, 'deliver']), ['date' => '2026-11-10'])->assertSessionHasErrors('date');
        $this->actingAs(wsUser())->post(route('warehouse.production-orders.change', [$arrived, 'arrive']), ['date' => '2026-11-10'])->assertSessionHasErrors('date');
        $this->actingAs(wsUser())->post(route('warehouse.production-orders.change', [$arrived, 'deliver-directly']), ['date' => '2026-11-10'])->assertSessionHasErrors('date');
        $this->actingAs(wsUser())->delete(route('warehouse.production-orders.undo', $waiting))->assertSessionHasErrors('date');
    });

    test('a draft, a cancelled order and an order of an archived preform can not change', function (Closure $make) {
        $order = $make();

        $this->actingAs(wsUser())
            ->post(route('warehouse.production-orders.change', [$order, 'arrive']), ['date' => '2026-11-09'])
            ->assertSessionHasErrors('date');

        expect($order->refresh()->warehouse_state)->toBe(WarehouseState::Waiting);
    })->with([
        'draft' => [fn () => wsProduction(wsPreform(), 'draft')],
        'cancelled' => [fn () => wsProduction(wsPreform(), 'cancelled')],
        'archived preform' => [fn () => wsProduction(Preform::factory()->archived()->create(['order_date' => '2026-11-01']))],
    ]);

    test('a pending preform can still receive goods', function () {
        $order = wsProduction(Preform::factory()->pending()->create(['order_date' => '2026-11-01']));

        $this->actingAs(wsUser())
            ->post(route('warehouse.production-orders.change', [$order, 'arrive']), ['date' => '2026-11-09'])
            ->assertSessionHasNoErrors();

        expect($order->refresh()->warehouse_state)->toBe(WarehouseState::Arrived);
    });

    test('needs warehouse.update: accounting and the factory may only look', function (RoleName $role) {
        $order = wsProduction(wsPreform());

        $this->actingAs(wsUser($role))
            ->post(route('warehouse.production-orders.change', [$order, 'arrive']), ['date' => '2026-11-09'])
            ->assertForbidden();

        expect($order->refresh()->warehouse_state)->toBe(WarehouseState::Waiting);
    })->with([RoleName::Accounting, RoleName::Factory]);
});

describe('a supplier order for a preform', function () {
    test('arriving is receiving: one concept, one set of changes', function () {
        $accounting = wsUser(RoleName::Accounting);
        $order = wsSupplier(wsPreform());

        $this->actingAs($accounting)
            ->post(route('warehouse.supplier-orders.change', [$order, 'arrive']), ['date' => '2026-11-09', 'note' => 'Two boxes'])
            ->assertSessionHasNoErrors();

        $order->refresh();

        expect($order->warehouse_state)->toBe(WarehouseState::Arrived)
            ->and($order->status->value)->toBe('received')
            ->and($order->received_on->toDateString())->toBe('2026-11-09')
            ->and($order->received_by)->toBe($accounting->id)
            ->and($order->warehouse_note)->toBe('Two boxes');

        $this->actingAs($accounting)->delete(route('warehouse.supplier-orders.undo', $order))->assertSessionHasNoErrors();

        expect($order->refresh()->warehouse_state)->toBe(WarehouseState::Waiting)
            ->and($order->status->value)->toBe('ordered')
            ->and($order->received_on)->toBeNull();
    });

    test('receiving it the old way also makes it arrived', function () {
        $order = wsSupplier(wsPreform());

        $this->actingAs(wsUser(RoleName::Accounting))
            ->post(route('supplier-orders.received', $order), ['received_on' => '2026-11-09'])
            ->assertSessionHasNoErrors();

        expect($order->refresh()->warehouse_state)->toBe(WarehouseState::Arrived);

        $this->actingAs(wsUser(RoleName::Accounting))->post(route('supplier-orders.reopen', $order))->assertSessionHasNoErrors();

        expect($order->refresh()->warehouse_state)->toBe(WarehouseState::Waiting);
    });

    test('delivered directly counts as received, and undoes back to ordered', function () {
        $order = wsSupplier(wsPreform());

        $this->actingAs(wsUser())
            ->post(route('warehouse.supplier-orders.change', [$order, 'deliver-directly']), ['date' => '2026-11-10'])
            ->assertSessionHasNoErrors();

        expect($order->refresh()->warehouse_state)->toBe(WarehouseState::DeliveredDirectly)
            ->and($order->status->value)->toBe('received')
            ->and($order->warehouse_delivered_on->toDateString())->toBe('2026-11-10');

        $this->actingAs(wsUser())->delete(route('warehouse.supplier-orders.undo', $order))->assertSessionHasNoErrors();

        expect($order->refresh()->warehouse_state)->toBe(WarehouseState::Waiting)
            ->and($order->status->value)->toBe('ordered');
    });

    test('delivered to the customer has to be undone before the receipt', function () {
        $order = wsSupplier(wsPreform(), 'received');

        $this->actingAs(wsUser())->post(route('warehouse.supplier-orders.change', [$order, 'deliver']), ['date' => '2026-11-10'])->assertSessionHasNoErrors();
        expect($order->refresh()->warehouse_state)->toBe(WarehouseState::Delivered);

        // The ordinary "undo receipt" refuses while it is delivered.
        $this->actingAs(wsUser(RoleName::Accounting))->post(route('supplier-orders.reopen', $order))->assertSessionHasErrors('status');
        expect($order->refresh()->warehouse_state)->toBe(WarehouseState::Delivered);

        $this->actingAs(wsUser())->delete(route('warehouse.supplier-orders.undo', $order))->assertSessionHasNoErrors();
        expect($order->refresh()->warehouse_state)->toBe(WarehouseState::Arrived);
    });

    test('accounting may press it through supplier_orders.update; the factory never can', function () {
        $order = wsSupplier(wsPreform());

        $this->actingAs(wsUser(RoleName::Factory))
            ->post(route('warehouse.supplier-orders.change', [$order, 'arrive']), ['date' => '2026-11-09'])
            ->assertForbidden();

        $this->actingAs(wsUser(RoleName::Accounting))
            ->post(route('warehouse.supplier-orders.change', [$order, 'arrive']), ['date' => '2026-11-09'])
            ->assertSessionHasNoErrors();

        expect($order->refresh()->warehouse_state)->toBe(WarehouseState::Arrived);
    });

    test('an order not linked to a preform, or cancelled, has no warehouse steps', function () {
        $unlinked = SupplierOrder::factory()->create();
        $cancelled = wsSupplier(wsPreform(), 'cancelled');

        foreach ([$unlinked, $cancelled] as $order) {
            $this->actingAs(wsUser())
                ->post(route('warehouse.supplier-orders.change', [$order, 'arrive']), ['date' => '2026-11-09'])
                ->assertSessionHasErrors('date');
        }
    });
});

describe('ready for delivery', function () {
    test('only when every order is arrived or delivered directly, and there is at least one', function () {
        $preform = wsPreform();

        expect(WarehouseStates::progress($preform)['state'])->toBeNull();

        $first = wsProduction($preform, 'arrived');
        $second = wsProduction($preform);
        $supplier = wsSupplier($preform, 'received');

        $progress = WarehouseStates::progress($preform);
        expect($progress)->toBe(['state' => 'partly', 'complete' => 2, 'total' => 3]);
        expect(Preform::query()->readyForDelivery()->pluck('id')->all())->toBe([]);

        $second->forceFill(['warehouse_state' => WarehouseState::DeliveredDirectly])->save();

        expect(WarehouseStates::progress($preform->refresh())['state'])->toBe('ready')
            ->and(Preform::query()->readyForDelivery()->pluck('id')->all())->toBe([$preform->id]);
    });

    test('a draft or a waiting supplier order keeps it from being ready, a cancelled one does not', function () {
        $preform = wsPreform();
        wsProduction($preform, 'arrived');
        wsProduction($preform, 'cancelled');

        expect(WarehouseStates::progress($preform)['state'])->toBe('ready');

        // Drafts are not counted: the factory has not got them.
        wsProduction($preform, 'draft');
        expect(WarehouseStates::progress($preform)['state'])->toBe('ready');

        wsSupplier($preform);
        expect(WarehouseStates::progress($preform)['state'])->toBe('partly');

        wsSupplier($preform, 'cancelled');
        expect(WarehouseStates::progress($preform)['total'])->toBe(2);
    });

    test('nothing is waiting when no order has arrived', function () {
        $preform = wsPreform();
        wsProduction($preform);
        wsSupplier($preform);

        expect(WarehouseStates::progress($preform)['state'])->toBe('waiting');
    });

    test('the list query and the single preform agree', function () {
        $preform = wsPreform();
        wsProduction($preform, 'arrived');
        wsProduction($preform);

        $row = Preform::query()->withWarehouseProgress()->findOrFail($preform->id);

        expect(WarehouseStates::progress($row))->toBe(WarehouseStates::progress(Preform::findOrFail($preform->id)));
    });
});

describe('delivering the preform', function () {
    test('hands over every arrived order today and leaves waiting ones alone', function () {
        $preform = wsPreform();
        $arrived = wsProduction($preform, 'arrived');
        $waiting = wsProduction($preform);
        $supplier = wsSupplier($preform, 'received');
        $user = wsUser();

        DeliverPreform::handle($preform, null, null, null, $user);

        expect($arrived->refresh()->warehouse_state)->toBe(WarehouseState::Delivered)
            ->and($arrived->warehouse_delivered_on->toDateString())->toBe('2026-11-10')
            ->and($arrived->warehouse_delivered_by)->toBe($user->id)
            ->and($supplier->refresh()->warehouse_state)->toBe(WarehouseState::Delivered)
            ->and($waiting->refresh()->warehouse_state)->toBe(WarehouseState::Waiting)
            ->and($preform->refresh()->status->value)->toBe('archived');
    });

    test('marking every order delivered does not archive the preform by itself', function () {
        $preform = wsPreform();
        $order = wsProduction($preform, 'arrived');

        $this->actingAs(wsUser())
            ->post(route('warehouse.production-orders.change', [$order, 'deliver']), ['date' => '2026-11-10'])
            ->assertSessionHasNoErrors();

        expect($preform->refresh()->status->value)->toBe('active');
    });

    test('through the schedule action too', function () {
        $preform = wsPreform();
        $order = wsProduction($preform, 'arrived');

        $this->actingAs(wsUser())->post(route('deliveries.delivered', $preform))->assertSessionHasNoErrors();

        expect($order->refresh()->warehouse_state)->toBe(WarehouseState::Delivered);
    });
});
