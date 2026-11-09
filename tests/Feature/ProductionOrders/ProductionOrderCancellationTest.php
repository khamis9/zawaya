<?php

use App\Enums\PreformStatus;
use App\Enums\ProductionOrderStatus;
use App\Enums\RoleName;
use App\Models\Customer;
use App\Models\Preform;
use App\Models\ProductionOrder;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
});

/**
 * A preform with two custom lines, written through the real endpoint, with a
 * production order generated for each. Returns the preform and its two lines.
 *
 * @return array{0: Preform, 1: User, 2: array<string, mixed>}
 */
function preformWithOrders(): array
{
    $seller = User::factory()->withRole(RoleName::Sales)->create();
    $payload = [
        'customer_id' => Customer::factory()->create()->id,
        'seller_id' => $seller->id,
        'order_date' => '2026-11-01',
        'delivery_date' => '2026-12-01',
        'lines' => [
            ['type' => 'custom', 'item_name' => 'Shelf', 'quantity' => 1, 'unit_price' => '100'],
            ['type' => 'custom', 'item_name' => 'Desk', 'quantity' => 2, 'unit_price' => '200'],
        ],
    ];

    test()->actingAs($seller)->post(route('preforms.store'), $payload)->assertSessionHasNoErrors();
    $preform = Preform::query()->sole();
    test()->actingAs($seller)->post(route('production-orders.generate', $preform));

    foreach ($preform->lines as $index => $line) {
        $payload['lines'][$index]['id'] = $line->id;
    }

    return [$preform, $seller, $payload];
}

function orderOfLine(Preform $preform, int $position): ProductionOrder
{
    return ProductionOrder::withTrashed()->where('preform_line_id', $preform->lines[$position]->id)->firstOrFail();
}

describe('lines removed or changed on a preform', function () {
    test('a sent order of a removed line is cancelled with the reason and logged', function () {
        [$preform, $seller, $payload] = preformWithOrders();
        $order = orderOfLine($preform, 1);
        $order->forceFill(['sent_at' => now()])->save();
        unset($payload['lines'][1]);

        $this->actingAs($seller)->put(route('preforms.update', $preform), $payload)->assertSessionHasNoErrors();

        $order->refresh();
        $entry = Activity::query()->where('event', 'cancelled')->where('subject_type', $order->getMorphClass())->sole();

        expect($order->status())->toBe(ProductionOrderStatus::Cancelled)
            ->and($order->cancel_reason)->toBe(__('production_orders.reasons.line_removed'))
            ->and($order->trashed())->toBeFalse()
            ->and($entry->properties['note'])->toBe(__('production_orders.reasons.line_removed'))
            ->and($preform->lines()->count())->toBe(1);
    });

    test('a draft order of a removed line is simply deleted', function () {
        [$preform, $seller, $payload] = preformWithOrders();
        $order = orderOfLine($preform, 1);
        unset($payload['lines'][1]);

        $this->actingAs($seller)->put(route('preforms.update', $preform), $payload);

        expect($order->fresh()->trashed())->toBeTrue()
            ->and($order->fresh()->cancelled_at)->toBeNull()
            ->and(orderOfLine($preform, 0)->trashed())->toBeFalse();
    });

    test('a changed quantity retires the order, and the line can get a new one', function () {
        [$preform, $seller, $payload] = preformWithOrders();
        $sent = orderOfLine($preform, 1);
        $sent->forceFill(['sent_at' => now()])->save();
        $draft = orderOfLine($preform, 0);
        $payload['lines'][1]['quantity'] = 5;
        $payload['lines'][0]['quantity'] = 3;

        $this->actingAs($seller)->put(route('preforms.update', $preform), $payload);

        expect($sent->fresh()->status())->toBe(ProductionOrderStatus::Cancelled)
            ->and($sent->fresh()->cancel_reason)->toBe(__('production_orders.reasons.line_changed'))
            ->and($draft->fresh()->trashed())->toBeTrue();

        $this->actingAs($seller)->post(route('production-orders.generate', $preform));

        // The cancelled order stays on record; each line has one live order again.
        expect(ProductionOrder::query()->count())->toBe(3)
            ->and(ProductionOrder::query()->whereNull('cancelled_at')->count())->toBe(2);
    });

    test('a price change leaves the orders alone', function () {
        [$preform, $seller, $payload] = preformWithOrders();
        $order = orderOfLine($preform, 1);
        $order->forceFill(['sent_at' => now()])->save();
        $payload['lines'][1]['unit_price'] = '999';

        $this->actingAs($seller)->put(route('preforms.update', $preform), $payload);

        expect($order->fresh()->status())->toBe(ProductionOrderStatus::Sent)
            ->and(ProductionOrder::query()->count())->toBe(2);
    });

    test('the factory sees the cancelled order with its reason', function () {
        [$preform, $seller, $payload] = preformWithOrders();
        $order = orderOfLine($preform, 1);
        $order->forceFill(['sent_at' => now()])->save();
        unset($payload['lines'][1]);
        $this->actingAs($seller)->put(route('preforms.update', $preform), $payload);

        $this->actingAs(User::factory()->withRole(RoleName::Factory)->create())
            ->get(route('production-orders.show', $order))
            ->assertInertia(fn (Assert $page) => $page
                ->where('order.status', 'cancelled')
                ->where('order.cancel_reason', __('production_orders.reasons.line_removed')));
    });

    test('cancelling and restoring the preform does not revive an order cancelled earlier', function () {
        [$preform, $seller, $payload] = preformWithOrders();
        $removed = orderOfLine($preform, 1);
        $removed->forceFill(['sent_at' => now()->subHour()])->save();
        $kept = orderOfLine($preform, 0);
        $kept->forceFill(['sent_at' => now()->subHour()])->save();
        unset($payload['lines'][1]);
        $this->actingAs($seller)->put(route('preforms.update', $preform), $payload);

        $this->actingAs($seller)->post(route('preforms.cancellation.store', $preform), ['reason' => 'Moved']);
        $this->actingAs(User::factory()->withRole(RoleName::Admin)->create())
            ->delete(route('preforms.cancellation.destroy', $preform));

        expect($preform->fresh()->status)->toBe(PreformStatus::Active)
            ->and($kept->fresh()->status())->toBe(ProductionOrderStatus::Sent)
            ->and($removed->fresh()->status())->toBe(ProductionOrderStatus::Cancelled);
    });
});

describe('cancelling a sent order', function () {
    test('sales cancels a sent order with a reason, and it is logged', function () {
        $seller = User::factory()->withRole(RoleName::Sales)->create();
        $order = ProductionOrder::factory()->sent()->create();

        $this->actingAs($seller)
            ->post(route('production-orders.cancel', $order), ['reason' => 'Customer changed the colour'])
            ->assertInertiaFlash('toast.message', __('production_orders.toasts.cancelled', ['name' => $order->model_name]));

        $entry = Activity::query()->where('event', 'cancelled')->where('subject_type', $order->getMorphClass())->sole();

        expect($order->fresh()->status())->toBe(ProductionOrderStatus::Cancelled)
            ->and($order->fresh()->cancel_reason)->toBe('Customer changed the colour')
            ->and($entry->causer_id)->toBe($seller->id);
    });

    test('a reason is required', function () {
        $this->actingAs(User::factory()->withRole(RoleName::Sales)->create())
            ->post(route('production-orders.cancel', ProductionOrder::factory()->sent()->create()), ['reason' => ''])
            ->assertSessionHasErrors('reason');
    });

    test('only an order the factory has, and not yet cancelled, can be cancelled', function (callable $factory) {
        $order = $factory();

        $this->actingAs(User::factory()->withRole(RoleName::Sales)->create())
            ->post(route('production-orders.cancel', $order), ['reason' => 'No'])
            ->assertInertiaFlash('toast.message', __('production_orders.errors.cannot_cancel'));

        expect($order->fresh()->cancel_reason)->toBeNull();
    })->with([
        'a draft' => [fn () => ProductionOrder::factory()->create()],
        'one already cancelled' => [fn () => ProductionOrder::factory()->sent()->cancelled()->create()],
    ]);

    test('it needs the permission to edit production orders', function (RoleName $role) {
        $this->actingAs(User::factory()->withRole($role)->create())
            ->post(route('production-orders.cancel', ProductionOrder::factory()->sent()->create()), ['reason' => 'No'])
            ->assertForbidden();
    })->with([RoleName::Factory, RoleName::Accounting]);
});

describe('deleting', function () {
    test('a sent order cannot be deleted, even by an administrator', function () {
        $order = ProductionOrder::factory()->sent()->create();

        $this->actingAs(User::factory()->withRole(RoleName::Admin)->create())
            ->delete(route('production-orders.destroy', $order))
            ->assertInertiaFlash('toast.message', __('production_orders.errors.sent_cannot_delete'));

        expect($order->fresh()->trashed())->toBeFalse()
            ->and($order->hasLinkedData())->toBeTrue();
    });

    test('a draft keeps the two-step delete', function () {
        $admin = User::factory()->withRole(RoleName::Admin)->create();
        $order = ProductionOrder::factory()->create();

        $this->actingAs($admin)->delete(route('production-orders.destroy', $order));

        expect($order->fresh()->trashed())->toBeTrue();

        $this->actingAs($admin)->delete(route('production-orders.force-delete', $order));

        expect(ProductionOrder::withTrashed()->find($order->id))->toBeNull();
    });
});
