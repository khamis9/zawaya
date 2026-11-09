<?php

use App\Enums\PreformStatus;
use App\Enums\ProductionOrderStatus;
use App\Enums\RoleName;
use App\Models\Customer;
use App\Models\Preform;
use App\Models\ProductionOrder;
use App\Models\User;
use App\Support\LineScope;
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

    test('a changed quantity keeps a sent order and flags it for review', function () {
        [$preform, $seller, $payload] = preformWithOrders();
        $sent = orderOfLine($preform, 1);
        $sent->forceFill(['sent_at' => now()])->save();
        $payload['lines'][1]['quantity'] = 3;

        $this->actingAs($seller)->put(route('preforms.update', $preform), $payload)->assertSessionHasNoErrors();

        $sent->refresh();
        $entry = Activity::query()->where('event', 'flagged_for_review')->where('subject_type', $sent->getMorphClass())->sole();

        expect($sent->status())->toBe(ProductionOrderStatus::Sent)
            ->and($sent->cancelled_at)->toBeNull()
            ->and($sent->needsReview())->toBeTrue()
            ->and($entry->causer_id)->toBe($seller->id)
            ->and($sent->updated_after_sending_at)->toBeNull()
            ->and(ProductionOrder::query()->count())->toBe(2);
    });

    test('a draft order is flagged too, not deleted', function () {
        [$preform, $seller, $payload] = preformWithOrders();
        $draft = orderOfLine($preform, 0);
        $payload['lines'][0]['quantity'] = 4;

        $this->actingAs($seller)->put(route('preforms.update', $preform), $payload);

        expect($draft->fresh()->trashed())->toBeFalse()
            ->and($draft->fresh()->needsReview())->toBeTrue();
    });

    test('the showroom sees what changed, and the factory sees nothing of it', function () {
        [$preform, $seller, $payload] = preformWithOrders();
        $order = orderOfLine($preform, 1);
        $order->forceFill(['sent_at' => now()])->save();
        $payload['lines'][1]['quantity'] = 5;
        $this->actingAs($seller)->put(route('preforms.update', $preform), $payload);

        $this->actingAs($seller)->get(route('production-orders.show', $order))
            ->assertInertia(fn (Assert $page) => $page
                ->where('order.review.changes', [['kind' => 'quantity', 'old' => 2, 'new' => 5]]));

        $factory = $this->actingAs(User::factory()->withRole(RoleName::Factory)->create());
        $show = $factory->get(route('production-orders.show', $order));
        $list = $factory->get(route('production-orders.index'));

        $show->assertInertia(fn (Assert $page) => $page->where('order.status', 'sent')->missing('order.review'));
        expect(json_encode($show->viewData('page')['props']['order']))->not->toContain('review')
            ->and(json_encode($list->viewData('page')['props']['orders']))->not->toContain('review');
    });

    test('changes are measured against the order as it was, and changing back clears the flag', function () {
        [$preform, $seller, $payload] = preformWithOrders();
        $order = orderOfLine($preform, 1);
        $order->forceFill(['sent_at' => now()])->save();

        $payload['lines'][1]['quantity'] = 3;
        $this->actingAs($seller)->put(route('preforms.update', $preform), $payload);
        $payload['lines'][1]['quantity'] = 4;
        $this->actingAs($seller)->put(route('preforms.update', $preform), $payload);

        $this->actingAs($seller)->get(route('production-orders.show', $order))
            ->assertInertia(fn (Assert $page) => $page->where('order.review.changes', [['kind' => 'quantity', 'old' => 2, 'new' => 4]]));
        expect(Activity::query()->where('event', 'flagged_for_review')->count())->toBe(1);

        $payload['lines'][1]['quantity'] = 2;
        $this->actingAs($seller)->put(route('preforms.update', $preform), $payload);

        expect($order->fresh()->needsReview())->toBeFalse();
    });

    test('added, removed and changed pieces are described', function () {
        $changes = LineScope::diff(
            ['quantity' => 1, 'sale_unit' => 'pieces', 'pieces' => ['Bed' => 1, 'Wardrobe' => 2, 'Mirror' => 1]],
            ['quantity' => 1, 'sale_unit' => 'pieces', 'pieces' => ['Bed' => 1, 'Wardrobe' => 3, 'Nightstand' => 2]],
        );

        expect($changes)->toBe([
            ['kind' => 'piece_quantity', 'name' => 'Wardrobe', 'old' => 2, 'new' => 3],
            ['kind' => 'piece_added', 'name' => 'Nightstand', 'new' => 2],
            ['kind' => 'piece_removed', 'name' => 'Mirror', 'old' => 1],
        ]);
    });

    test('saving the order clears the flag, and a real change tells the factory', function () {
        [$preform, $seller, $payload] = preformWithOrders();
        $order = orderOfLine($preform, 1);
        $order->forceFill(['sent_at' => now()])->save();
        $payload['lines'][1]['quantity'] = 3;
        $this->actingAs($seller)->put(route('preforms.update', $preform), $payload);

        $this->actingAs($seller)
            ->put(route('production-orders.update', $order), [
                'model_name' => $order->model_name,
                'items' => [['id' => $order->items->sole()->id, 'name' => 'Desk', 'quantity' => 3]],
            ])
            ->assertSessionHasNoErrors();

        $order->refresh();

        expect($order->needsReview())->toBeFalse()
            ->and($order->review_baseline)->toBeNull()
            ->and($order->updated_after_sending_at)->not->toBeNull();
    });

    test('saving an order that already matches clears the flag without alerting the factory', function () {
        [$preform, $seller, $payload] = preformWithOrders();
        $order = orderOfLine($preform, 1);
        $order->forceFill(['sent_at' => now()])->save();
        $payload['lines'][1]['quantity'] = 3;
        $this->actingAs($seller)->put(route('preforms.update', $preform), $payload);

        // The order already says what the preform now says: saving it as it is.
        $this->actingAs($seller)
            ->put(route('production-orders.update', $order), [
                'model_name' => $order->model_name,
                'items' => [['id' => $order->items->sole()->id, 'name' => 'Desk', 'quantity' => 2]],
            ]);

        expect($order->fresh()->needsReview())->toBeFalse()
            ->and($order->fresh()->updated_after_sending_at)->toBeNull();
    });

    test('removing the flagged line still cancels the sent order and drops the flag', function () {
        [$preform, $seller, $payload] = preformWithOrders();
        $order = orderOfLine($preform, 1);
        $order->forceFill(['sent_at' => now()])->save();
        $payload['lines'][1]['quantity'] = 3;
        $this->actingAs($seller)->put(route('preforms.update', $preform), $payload);
        unset($payload['lines'][1]);
        $this->actingAs($seller)->put(route('preforms.update', $preform), $payload);

        expect($order->fresh()->status())->toBe(ProductionOrderStatus::Cancelled)
            ->and($order->fresh()->needsReview())->toBeFalse();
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
