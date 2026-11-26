<?php

use App\Enums\NotificationType;
use App\Enums\RoleName;
use App\Models\Customer;
use App\Models\Preform;
use App\Models\ProductionOrder;
use App\Models\Supplier;
use App\Models\SupplierOrder;
use App\Models\User;
use App\Notifications\AppNotification;
use App\Support\NotificationText;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use NotificationChannels\WebPush\WebPushChannel;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->travelTo('2026-11-10 09:00:00');

    $this->admin = User::factory()->withRole(RoleName::Admin)->create();
    $this->sales = User::factory()->withRole(RoleName::Sales)->create();
    $this->accounting = User::factory()->withRole(RoleName::Accounting)->create();
    $this->factory = User::factory()->withRole(RoleName::Factory)->create();
});

/**
 * Who received a notification of this type.
 *
 * @return list<int>
 */
function notifiedOf(NotificationType $type): array
{
    return User::query()->get()
        ->filter(fn (User $user): bool => Notification::sent($user, AppNotification::class, fn (AppNotification $n): bool => $n->type === $type)->isNotEmpty())
        ->map(fn (User $user): int => $user->id)
        ->sort()->values()->all();
}

/**
 * A preform made through the form, with one production order per line.
 *
 * @return array{0: Preform, 1: array<string, mixed>}
 */
function notifiedPreformWithOrders(User $seller): array
{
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

    return [$preform, $payload];
}

describe('production orders reach the factory view only', function () {
    test('sending one order notifies the factory, not the sender, admins or accounting', function () {
        Notification::fake();
        User::factory()->withRole(RoleName::Factory)->inactive()->create();
        $order = ProductionOrder::factory()->create();

        $this->actingAs($this->sales)->post(route('production-orders.send', $order))->assertSessionHasNoErrors();

        expect(notifiedOf(NotificationType::ProductionOrderSent))->toBe([$this->factory->id]);
    });

    test('sending all drafts of a preform is one notification with the count', function () {
        Notification::fake();
        [$preform] = notifiedPreformWithOrders($this->sales);

        $this->actingAs($this->sales)->post(route('production-orders.send-all', $preform));

        Notification::assertSentToTimes($this->factory, AppNotification::class, 1);
        Notification::assertSentTo($this->factory, fn (AppNotification $n): bool => $n->params['count'] === 2
            && $n->key === 'notifications.text.production_order_sent_many');
    });

    test('a real change to a sent order notifies the factory; saving it unchanged does not', function () {
        $order = ProductionOrder::factory()->sent()->create();
        $item = $order->items()->create(['name' => 'Desk', 'quantity' => 2, 'position' => 0]);
        Notification::fake();

        $this->actingAs($this->sales)->put(route('production-orders.update', $order), [
            'model_name' => $order->model_name,
            'items' => [['id' => $item->id, 'name' => 'Desk', 'quantity' => 2]],
        ])->assertSessionHasNoErrors();

        Notification::assertNothingSent();

        $this->actingAs($this->sales)->put(route('production-orders.update', $order), [
            'model_name' => $order->model_name,
            'items' => [['id' => $item->id, 'name' => 'Desk', 'quantity' => 3]],
        ])->assertSessionHasNoErrors();

        expect(notifiedOf(NotificationType::ProductionOrderUpdated))->toBe([$this->factory->id]);
    });

    test('cancelling a sent order notifies the factory', function () {
        $order = ProductionOrder::factory()->sent()->create();
        Notification::fake();

        $this->actingAs($this->sales)->post(route('production-orders.cancel', $order), ['reason' => 'Customer changed the colour']);

        expect(notifiedOf(NotificationType::ProductionOrderCancelled))->toBe([$this->factory->id]);
    });

    test('removing a line whose order was sent notifies the factory of the cancellation', function () {
        [$preform, $payload] = notifiedPreformWithOrders($this->sales);
        $this->actingAs($this->sales)->post(route('production-orders.send-all', $preform));
        Notification::fake();

        unset($payload['lines'][1]);
        $this->actingAs($this->sales)->put(route('preforms.update', $preform), $payload)->assertSessionHasNoErrors();

        expect(notifiedOf(NotificationType::ProductionOrderCancelled))->toBe([$this->factory->id]);
    });

    test('the factory text names the order, never a price', function () {
        $order = ProductionOrder::factory()->create(['model_name' => 'Milano']);
        $order->preform->update(['total' => '4500.00']);
        Notification::fake();

        $this->actingAs($this->sales)->post(route('production-orders.send', $order));

        Notification::assertSentTo($this->factory, function (AppNotification $n) use ($order): bool {
            $text = $n->toWebPush($this->factory)->toArray()['body'];

            return str_contains($text, 'Milano')
                && str_contains($text, '#'.$order->preform->number)
                && ! str_contains($text, '$')
                && ! str_contains($text, '4500')
                && ! str_contains(json_encode($n->toArray($this->factory)), '4500');
        });
    });
});

test('a cancelled preform reaches the showroom and its sent orders reach the factory', function () {
    [$preform] = notifiedPreformWithOrders($this->sales);
    $this->actingAs($this->sales)->post(route('production-orders.send-all', $preform));
    Notification::fake();

    $this->actingAs($this->sales)->post(route('preforms.cancellation.store', $preform), ['reason' => 'Customer moved abroad'])
        ->assertSessionHasNoErrors();

    expect(notifiedOf(NotificationType::PreformCancelled))->toBe([$this->admin->id, $this->accounting->id])
        ->and(notifiedOf(NotificationType::ProductionOrderCancelled))->toBe([$this->factory->id]);
});

test('goods received for a preform reach the showroom, not the factory or the actor', function () {
    $preform = Preform::factory()->create();
    $order = SupplierOrder::factory()->create(['supplier_id' => Supplier::factory(), 'preform_id' => $preform->id, 'customer_id' => $preform->customer_id]);
    $withoutPreform = SupplierOrder::factory()->create();
    Notification::fake();

    $this->actingAs($this->accounting)->post(route('supplier-orders.received', $withoutPreform), ['received_on' => '2026-11-10']);
    Notification::assertNothingSent();

    $this->actingAs($this->accounting)->post(route('supplier-orders.received', $order), ['received_on' => '2026-11-10'])
        ->assertSessionHasNoErrors();

    expect(notifiedOf(NotificationType::SupplierGoodsArrived))->toBe([$this->admin->id, $this->sales->id]);
    Notification::assertSentTo($this->sales, fn (AppNotification $n): bool => $n->params['number'] === $preform->number);
});

test('a new maintenance request reaches the people who handle requests', function () {
    Notification::fake();

    $this->actingAs($this->sales)->post(route('maintenance.store'), [
        'customer_id' => Customer::factory()->create()->id,
        'preform_id' => null,
        'requested_on' => '2026-11-08',
        'visit_on' => null,
        'details' => 'Loose leg on the sofa',
        'handled_by' => 'Abu Ali',
    ])->assertSessionHasNoErrors();

    expect(notifiedOf(NotificationType::MaintenanceRequested))->toBe([$this->admin->id]);
});

test('the actor is never notified, even an admin who holds every permission', function () {
    Notification::fake();

    $this->actingAs($this->admin)->post(route('maintenance.store'), [
        'customer_id' => Customer::factory()->create()->id,
        'requested_on' => '2026-11-08',
        'details' => 'Scratched door',
    ])->assertSessionHasNoErrors();

    expect(notifiedOf(NotificationType::MaintenanceRequested))->toBe([]);
});

describe('delivery reminders', function () {
    test('tomorrow\'s deliveries reach everyone who sees the schedule, with the count', function () {
        $this->travelTo('2026-11-10 18:00:00');
        Preform::factory()->count(2)->create(['delivery_date' => '2026-11-11']);
        Preform::factory()->pending()->create(['delivery_date' => '2026-11-11']);
        Notification::fake();

        $this->artisan('notifications:deliveries-tomorrow')->assertSuccessful();

        expect(notifiedOf(NotificationType::DeliveriesTomorrow))->toBe([$this->admin->id, $this->sales->id, $this->accounting->id]);
        Notification::assertSentTo($this->sales, fn (AppNotification $n): bool => $n->params['count'] === 2);
    });

    test('nothing is sent when there is nothing tomorrow or nothing late', function () {
        Preform::factory()->create(['delivery_date' => '2026-11-20']);
        Notification::fake();

        $this->artisan('notifications:deliveries-tomorrow')->assertSuccessful();
        $this->artisan('notifications:deliveries-overdue')->assertSuccessful();

        Notification::assertNothingSent();
    });

    test('overdue deliveries reach the people who can reschedule them', function () {
        Preform::factory()->create(['delivery_date' => '2026-11-05']);
        Notification::fake();

        $this->artisan('notifications:deliveries-overdue')->assertSuccessful();

        expect(notifiedOf(NotificationType::DeliveriesOverdue))->toBe([$this->admin->id, $this->sales->id]);
    });
});

describe('delivery', function () {
    test('notifications are queued, not sent during the request', function () {
        Queue::fake();

        $this->actingAs($this->sales)->post(route('maintenance.store'), [
            'customer_id' => Customer::factory()->create()->id,
            'requested_on' => '2026-11-08',
            'details' => 'Wobbly table',
        ])->assertSessionHasNoErrors();

        Queue::assertPushed(SendQueuedNotifications::class, fn (SendQueuedNotifications $job): bool => $job->notification instanceof AppNotification);
        expect($this->admin->notifications()->count())->toBe(0);
    });

    test('the bell always gets it; push only with a device and the type switched on', function () {
        $notification = new AppNotification(NotificationType::MaintenanceRequested, ['customer' => 'Rami']);

        expect($notification->via($this->admin))->toBe(['database']);

        $this->admin->updatePushSubscription('https://fcm.googleapis.com/fcm/send/abc', 'key', 'token', 'aes128gcm');
        expect($notification->via($this->admin->fresh()))->toBe(['database', WebPushChannel::class]);

        $this->admin->forceFill(['notification_preferences' => ['maintenance_requested' => false]])->save();
        expect($notification->via($this->admin->fresh()))->toBe(['database']);
    });

    test('the bell stores the key and parameters, and reads them in each language', function () {
        $this->admin->notify(new AppNotification(NotificationType::MaintenanceRequested, ['customer' => 'Rami'], '/maintenance/1'));
        $stored = $this->admin->notifications()->sole();

        expect($stored->type)->toBe('maintenance_requested')
            ->and($stored->data)->toMatchArray(['key' => 'notifications.text.maintenance_requested', 'params' => ['customer' => 'Rami']])
            ->and(NotificationText::render($stored->data, 'en'))->toBe('New maintenance request: Rami.')
            ->and(NotificationText::render($stored->data, 'ar'))->toBe('طلب صيانة جديد: Rami.');
    });
});
