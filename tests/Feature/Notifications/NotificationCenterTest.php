<?php

use App\Enums\NotificationType;
use App\Enums\RoleName;
use App\Models\User;
use App\Notifications\AppNotification;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
});

function bellEntry(User $user, string $customer = 'Rami'): string
{
    $user->notify(new AppNotification(NotificationType::MaintenanceRequested, ['customer' => $customer], '/maintenance/1'));

    return (string) $user->notifications()->latest()->value('id');
}

describe('the bell', function () {
    test('it shows the unread count on every page and the latest entries in the reader\'s language', function () {
        $user = User::factory()->withRole(RoleName::Admin)->arabic()->create();
        bellEntry($user);

        $this->actingAs($user)->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page->where('notifications.unread', 1));

        $this->actingAs($user)->getJson(route('notifications.latest'))
            ->assertOk()
            ->assertJsonPath('unread', 1)
            ->assertJsonPath('items.0.text', 'طلب صيانة جديد: Rami.')
            ->assertJsonPath('items.0.url', '/maintenance/1')
            ->assertJsonPath('items.0.read_at', null);
    });

    test('marking one and all as read', function () {
        $user = User::factory()->create();
        $first = bellEntry($user);
        bellEntry($user, 'Nadia');

        $this->actingAs($user)->postJson(route('notifications.read', $first))->assertJson(['unread' => 1]);
        $this->actingAs($user)->postJson(route('notifications.read-all'))->assertJson(['unread' => 0]);

        expect($user->unreadNotifications()->count())->toBe(0);
    });

    test('nobody reads or marks someone else\'s notifications', function () {
        $owner = User::factory()->create();
        $id = bellEntry($owner);
        $other = User::factory()->create();

        $this->actingAs($other)->postJson(route('notifications.read', $id))->assertNotFound();
        $this->actingAs($other)->getJson(route('notifications.latest'))->assertJsonPath('unread', 0)->assertJsonCount(0, 'items');

        expect($owner->unreadNotifications()->count())->toBe(1);
    });

    test('the full list filters unread ones', function () {
        $user = User::factory()->create();
        $read = bellEntry($user);
        bellEntry($user, 'Nadia');
        $user->notifications()->whereKey($read)->first()->markAsRead();

        $this->actingAs($user)->get(route('notifications.index', ['filter' => 'unread']))
            ->assertInertia(fn (Assert $page) => $page
                ->component('notifications/index')
                ->has('notifications.data', 1)
                ->where('notifications.data.0.text', 'New maintenance request: Nadia.')
                ->where('unread', 1));
    });

    test('guests are sent to the login page', function () {
        $this->get(route('notifications.index'))->assertRedirect(route('login'));
        $this->getJson(route('notifications.latest'))->assertUnauthorized();
    });
});

describe('notification settings', function () {
    test('a device subscribes and unsubscribes; a user can have several', function () {
        $user = User::factory()->create();

        foreach (['https://fcm.googleapis.com/fcm/send/one', 'https://fcm.googleapis.com/fcm/send/two'] as $endpoint) {
            $this->actingAs($user)->postJson(route('notification-settings.subscribe'), [
                'endpoint' => $endpoint,
                'keys' => ['p256dh' => 'public-key', 'auth' => 'auth-token'],
                'content_encoding' => 'aes128gcm',
            ])->assertNoContent();
        }

        expect($user->pushSubscriptions()->count())->toBe(2);

        $this->actingAs($user)->deleteJson(route('notification-settings.unsubscribe'), ['endpoint' => 'https://fcm.googleapis.com/fcm/send/one'])
            ->assertNoContent();

        expect($user->pushSubscriptions()->pluck('endpoint')->all())->toBe(['https://fcm.googleapis.com/fcm/send/two']);
    });

    test('a shared device belongs to whoever turned notifications on last', function () {
        $first = User::factory()->create();
        $second = User::factory()->create();
        $subscription = ['endpoint' => 'https://fcm.googleapis.com/fcm/send/tablet', 'keys' => ['p256dh' => 'k', 'auth' => 'a']];

        $this->actingAs($first)->postJson(route('notification-settings.subscribe'), $subscription);
        $this->actingAs($second)->postJson(route('notification-settings.subscribe'), $subscription);

        expect($first->pushSubscriptions()->count())->toBe(0)
            ->and($second->pushSubscriptions()->count())->toBe(1);
    });

    test('only a browser push service is accepted as an endpoint, never an address of the server\'s own network', function (string $endpoint) {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->postJson(route('notification-settings.subscribe'), ['endpoint' => $endpoint, 'keys' => ['p256dh' => 'k', 'auth' => 'a']])
            ->assertJsonValidationErrors('endpoint');

        expect($user->pushSubscriptions()->count())->toBe(0);
    })->with([
        'http://127.0.0.1:5432/x',
        'https://169.254.169.254/latest/meta-data',
        'https://fcm.googleapis.com.evil.test/x',
        'http://fcm.googleapis.com/fcm/send/x',
    ]);

    test('a subscription needs its keys', function () {
        $this->actingAs(User::factory()->create())
            ->postJson(route('notification-settings.subscribe'), ['endpoint' => 'https://fcm.googleapis.com/fcm/send/x'])
            ->assertJsonValidationErrors(['keys.p256dh', 'keys.auth']);
    });

    test('the page lists only the types this user can receive', function (RoleName $role, array $types) {
        $this->actingAs(User::factory()->withRole($role)->create())
            ->get(route('notification-settings.edit'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('settings/notifications')
                ->where('types', fn ($shown) => collect($shown)->pluck('type')->all() === $types));
    })->with([
        'factory' => [RoleName::Factory, ['production_order_sent', 'production_order_updated', 'production_order_cancelled', 'weekly_plan_ready']],
        'sales' => [RoleName::Sales, ['deliveries_tomorrow', 'deliveries_overdue', 'supplier_goods_arrived', 'preform_cancelled', 'weekly_plan_ready']],
        'accounting' => [RoleName::Accounting, ['deliveries_tomorrow', 'supplier_goods_arrived', 'preform_cancelled', 'weekly_plan_ready']],
    ]);

    test('muting a type stops its push but keeps it in the bell', function () {
        $user = User::factory()->withRole(RoleName::Sales)->create();

        $this->actingAs($user)->put(route('notification-settings.update'), ['push' => [
            'deliveries_tomorrow' => false,
            'deliveries_overdue' => true,
            'supplier_goods_arrived' => true,
            'preform_cancelled' => true,
            'weekly_plan_ready' => true,
            'production_order_sent' => false,
        ]])->assertSessionHasNoErrors();

        $user->refresh();

        expect($user->notification_preferences)->toEqual([
            'deliveries_tomorrow' => false,
            'deliveries_overdue' => true,
            'supplier_goods_arrived' => true,
            'preform_cancelled' => true,
            'weekly_plan_ready' => true,
        ])
            ->and($user->wantsPush(NotificationType::DeliveriesTomorrow))->toBeFalse()
            ->and((new AppNotification(NotificationType::DeliveriesTomorrow, ['count' => 1]))->via($user))->toBe(['database']);
    });

    test('the test button notifies the person who pressed it, and nobody else', function () {
        Notification::fake();
        $user = User::factory()->create();
        $other = User::factory()->withRole(RoleName::Admin)->create();

        $this->actingAs($user)->post(route('notification-settings.test'))->assertSessionHasNoErrors();

        Notification::assertSentTo($user, fn (AppNotification $n): bool => $n->type === NotificationType::Test);
        Notification::assertNotSentTo($other, AppNotification::class);
    });
});
