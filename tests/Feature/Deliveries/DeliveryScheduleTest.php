<?php

use App\Enums\PermissionName;
use App\Enums\PreformStatus;
use App\Enums\RoleName;
use App\Models\Payment;
use App\Models\Preform;
use App\Models\User;
use App\Support\DeliverySchedule;
use Database\Seeders\RolesAndPermissionsSeeder;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    // A Tuesday, so the week runs Monday 9 to Sunday 15 November.
    $this->travelTo('2026-11-10 09:00:00');
});

function deliverySales(): User
{
    return User::factory()->withRole(RoleName::Sales)->create();
}

/**
 * @param  array<string, mixed>  $attributes
 */
function deliveryPreform(string $date, array $attributes = []): Preform
{
    return Preform::factory()->create(['delivery_date' => $date, 'order_date' => '2026-11-01', ...$attributes]);
}

describe('the schedule', function () {
    test('a day lists active preforms in the order the team set, then by number', function () {
        $c = deliveryPreform('2026-11-12', ['delivery_position' => 1]);
        $a = deliveryPreform('2026-11-12', ['delivery_position' => 2]);
        $unplaced = deliveryPreform('2026-11-12');
        deliveryPreform('2026-11-12', ['status' => PreformStatus::Pending]);
        deliveryPreform('2026-11-12', ['status' => PreformStatus::Archived]);
        Preform::factory()->cancelled()->create(['delivery_date' => '2026-11-12']);
        deliveryPreform('2026-11-13');

        $this->actingAs(deliverySales())
            ->get(route('deliveries.index', ['date' => '2026-11-12']))
            ->assertInertia(fn (Assert $page) => $page
                ->component('deliveries/index')
                ->where('view', 'day')
                ->has('days', 1)
                ->where('days.0.date', '2026-11-12')
                ->has('days.0.deliveries', 3)
                ->where('days.0.deliveries.0.id', $c->id)
                ->where('days.0.deliveries.1.id', $a->id)
                ->where('days.0.deliveries.2.id', $unplaced->id));
    });

    test('opens on today without a date, and ignores one that is not a date', function () {
        $sales = deliverySales();

        $this->actingAs($sales)->get(route('deliveries.index'))->assertInertia(fn (Assert $page) => $page->where('date', '2026-11-10'));
        $this->actingAs($sales)->get(route('deliveries.index', ['date' => 'nonsense']))->assertInertia(fn (Assert $page) => $page->where('date', '2026-11-10'));
    });

    test('the week view is a window of consecutive days around the day it starts on, not a Monday-to-Sunday week', function () {
        $thursday = deliveryPreform('2026-11-12');
        $nextMonday = deliveryPreform('2026-11-16');

        $this->actingAs(deliverySales())
            ->get(route('deliveries.index', ['view' => 'week', 'date' => '2026-11-12']))
            ->assertInertia(fn (Assert $page) => $page
                ->where('view', 'week')
                // The date is the day the strip starts on; 14 days come before it, 27 after.
                ->where('date', '2026-11-12')
                ->has('days', DeliverySchedule::WINDOW_DAYS)
                ->where('days.0.date', '2026-10-29')
                ->where('days.14.date', '2026-11-12')
                ->where('days.41.date', '2026-12-09')
                ->where('days.14.deliveries.0.id', $thursday->id)
                // Sunday and the Monday after it are in the same window, so a card can go from one to the other.
                ->where('days.17.date', '2026-11-15')
                ->where('days.18.date', '2026-11-16')
                ->where('days.18.deliveries.0.id', $nextMonday->id));
    });

    test('the window follows the start day, whatever weekday it is', function () {
        foreach (['2026-11-14', '2026-11-15', '2026-11-16', '2027-02-28'] as $start) {
            $this->actingAs(deliverySales())
                ->get(route('deliveries.index', ['view' => 'week', 'date' => $start]))
                ->assertInertia(fn (Assert $page) => $page
                    ->where('days.14.date', $start)
                    ->has('days', DeliverySchedule::WINDOW_DAYS));
        }
    });

    test('the day view still shows just the one day', function () {
        deliveryPreform('2026-11-12');

        $this->actingAs(deliverySales())
            ->get(route('deliveries.index', ['view' => 'day', 'date' => '2026-11-12']))
            ->assertInertia(fn (Assert $page) => $page->has('days', 1)->where('days.0.date', '2026-11-12'));
    });

    test('a delivery can be moved from a Sunday to the Monday after it, inside one window', function () {
        $sunday = deliveryPreform('2026-11-15');
        $sales = User::factory()->withRole(RoleName::Sales)->create();
        $sales->givePermissionTo('deliveries.update');

        $this->actingAs($sales)->put(route('deliveries.reschedule', $sunday), ['delivery_date' => '2026-11-16'])->assertRedirect();

        expect($sunday->fresh()->delivery_date->toDateString())->toBe('2026-11-16');

        $this->actingAs($sales)
            ->get(route('deliveries.index', ['view' => 'week', 'date' => '2026-11-12']))
            ->assertInertia(fn (Assert $page) => $page->where('days.18.deliveries.0.id', $sunday->id));
    });

    test('shows how many deliveries are overdue and since when', function () {
        deliveryPreform('2026-11-03');
        deliveryPreform('2026-11-08');
        deliveryPreform('2026-11-09', ['status' => PreformStatus::Archived]);
        deliveryPreform('2026-11-12');

        $this->actingAs(deliverySales())
            ->get(route('deliveries.index'))
            ->assertInertia(fn (Assert $page) => $page->where('overdue', ['count' => 2, 'oldest' => '2026-11-03']));
    });

    test('a delivery carries what the team needs, including what is still owed', function () {
        $preform = deliveryPreform('2026-11-12', ['total' => '1000.00', 'delivery_note' => 'Call first']);
        Payment::factory()->create(['preform_id' => $preform->id, 'customer_id' => $preform->customer_id, 'amount' => '400.00']);

        $this->actingAs(deliverySales())
            ->get(route('deliveries.index', ['date' => '2026-11-12']))
            ->assertInertia(fn (Assert $page) => $page
                ->where('days.0.deliveries.0.number', $preform->number)
                ->where('days.0.deliveries.0.customer_name', $preform->customer->name)
                ->where('days.0.deliveries.0.floor', $preform->customer->floor)
                ->where('days.0.deliveries.0.note', 'Call first')
                ->where('days.0.deliveries.0.remaining', '600.00')
                ->where('shows_amounts', true));
    });
});

describe('editing', function () {
    test('rescheduling changes the preform delivery date, puts it last on the new day and is logged', function () {
        $first = deliveryPreform('2026-11-13', ['delivery_position' => 1]);
        $moving = deliveryPreform('2026-11-12');
        $sales = deliverySales();

        $this->actingAs($sales)
            ->put(route('deliveries.reschedule', $moving), ['delivery_date' => '2026-11-13'])
            ->assertSessionHasNoErrors();

        $moving->refresh();
        $entry = Activity::query()->where('subject_id', $moving->id)->where('subject_type', $moving->getMorphClass())->where('event', 'updated')->sole();

        expect($moving->delivery_date->toDateString())->toBe('2026-11-13')
            ->and($moving->delivery_position)->toBe(2)
            ->and($first->fresh()->delivery_position)->toBe(1)
            ->and($entry->causer_id)->toBe($sales->id)
            ->and($entry->attribute_changes['attributes']['delivery_date'])->toBe('2026-11-13')
            ->and($entry->attribute_changes['old']['delivery_date'])->toBe('2026-11-12');
    });

    test('a delivery cannot be rescheduled before the order was taken', function () {
        $preform = deliveryPreform('2026-11-12');

        $this->actingAs(deliverySales())
            ->put(route('deliveries.reschedule', $preform), ['delivery_date' => '2026-10-31'])
            ->assertSessionHasErrors('delivery_date');

        expect($preform->fresh()->delivery_date->toDateString())->toBe('2026-11-12');
    });

    test('a reschedule (a drag to another day) answers with an Undo that puts it back in its place', function () {
        $first = deliveryPreform('2026-11-12', ['delivery_position' => 1]);
        $moving = deliveryPreform('2026-11-12', ['delivery_position' => 2]);
        $third = deliveryPreform('2026-11-12', ['delivery_position' => 3]);
        $there = deliveryPreform('2026-11-14', ['delivery_position' => 1]);
        $sales = deliverySales();

        $this->actingAs($sales)
            ->put(route('deliveries.reschedule', $moving), ['delivery_date' => '2026-11-14'])
            ->assertSessionHasNoErrors()
            ->assertInertiaFlash('toast.action.label', __('common.undo'))
            ->assertInertiaFlash('toast.action.method', 'put')
            ->assertInertiaFlash('toast.action.url', route('deliveries.reschedule', $moving, absolute: false))
            ->assertInertiaFlash('toast.action.data', ['delivery_date' => '2026-11-12', 'position' => 2]);

        // Last on its new day.
        expect($moving->fresh()->delivery_date->toDateString())->toBe('2026-11-14')
            ->and($moving->fresh()->delivery_position)->toBe(2)
            ->and($there->fresh()->delivery_position)->toBe(1);

        // Undo: back on the 12th, second again, the others moved down to make room.
        $this->actingAs($sales)
            ->put(route('deliveries.reschedule', $moving), ['delivery_date' => '2026-11-12', 'position' => 2])
            ->assertSessionHasNoErrors();

        $order = fn () => DeliverySchedule::onDay('2026-11-12')->pluck('id')->all();

        expect($order())->toBe([$first->id, $moving->id, $third->id])
            ->and(Activity::query()->where('subject_id', $moving->id)->where('subject_type', $moving->getMorphClass())->where('event', 'updated')->count())->toBe(2);
    });

    test('an undo with a place beyond the day puts the delivery last', function () {
        $only = deliveryPreform('2026-11-12', ['delivery_position' => 1]);
        $moving = deliveryPreform('2026-11-14');

        $this->actingAs(deliverySales())
            ->put(route('deliveries.reschedule', $moving), ['delivery_date' => '2026-11-12', 'position' => 9])
            ->assertSessionHasNoErrors();

        expect(DeliverySchedule::onDay('2026-11-12')->pluck('id')->all())->toBe([$only->id, $moving->id]);
    });

    test('a card dropped at a place on another day lands exactly there and the day is renumbered', function (int $position, array $expected) {
        $thursday = deliveryPreform('2026-11-19', ['delivery_position' => 1]);
        $one = deliveryPreform('2026-11-20', ['delivery_position' => 1]);
        $two = deliveryPreform('2026-11-20', ['delivery_position' => 2]);
        $sales = deliverySales();

        $this->actingAs($sales)
            ->put(route('deliveries.reschedule', $thursday), ['delivery_date' => '2026-11-20', 'position' => $position])
            ->assertSessionHasNoErrors()
            ->assertInertiaFlash('toast.action.data', ['delivery_date' => '2026-11-19', 'position' => 1]);

        $names = [$thursday->id => 'moved', $one->id => 'one', $two->id => 'two'];
        $order = DeliverySchedule::onDay('2026-11-20')->pluck('id')->map(fn (int $id): string => $names[$id])->all();

        expect($order)->toBe($expected)
            ->and(DeliverySchedule::onDay('2026-11-20')->pluck('delivery_position')->all())->toBe([1, 2, 3]);

        // Undo sends it back to Thursday, first, and the Friday order is as it was.
        $this->actingAs($sales)
            ->put(route('deliveries.reschedule', $thursday), ['delivery_date' => '2026-11-19', 'position' => 1])
            ->assertSessionHasNoErrors();

        expect(DeliverySchedule::onDay('2026-11-19')->pluck('id')->all())->toBe([$thursday->id])
            ->and(DeliverySchedule::onDay('2026-11-20')->pluck('id')->all())->toBe([$one->id, $two->id]);
    })->with([
        'before the first' => [1, ['moved', 'one', 'two']],
        'between the two' => [2, ['one', 'moved', 'two']],
        'after the last' => [3, ['one', 'two', 'moved']],
    ]);

    test('a drop on an empty day makes it the only delivery there', function () {
        $moving = deliveryPreform('2026-11-19', ['delivery_position' => 1]);

        $this->actingAs(deliverySales())
            ->put(route('deliveries.reschedule', $moving), ['delivery_date' => '2026-11-21', 'position' => 1])
            ->assertSessionHasNoErrors();

        expect(DeliverySchedule::onDay('2026-11-21')->pluck('id')->all())->toBe([$moving->id])
            ->and($moving->fresh()->delivery_position)->toBe(1);
    });

    test('a place must be a whole number from 1', function (mixed $position) {
        $preform = deliveryPreform('2026-11-12');

        $this->actingAs(deliverySales())
            ->put(route('deliveries.reschedule', $preform), ['delivery_date' => '2026-11-14', 'position' => $position])
            ->assertSessionHasErrors('position');
    })->with([0, -1, 'first', 1.5]);

    test('only active preforms can be changed from the schedule', function (string $route, string $method, array $data) {
        $preform = deliveryPreform('2026-11-12', ['status' => PreformStatus::Archived]);

        $this->actingAs(deliverySales())
            ->{$method}(route($route, $preform), $data)
            ->assertInertiaFlash('toast.message', __('deliveries.errors.not_deliverable'));

        expect($preform->fresh()->status)->toBe(PreformStatus::Archived)
            ->and($preform->fresh()->delivery_date->toDateString())->toBe('2026-11-12');
    })->with([
        'reschedule' => ['deliveries.reschedule', 'put', ['delivery_date' => '2026-11-20']],
        'note' => ['deliveries.note', 'put', ['note' => 'x']],
        'delivered' => ['deliveries.delivered', 'post', []],
        'postpone' => ['deliveries.postpone', 'post', ['note' => 'later']],
    ]);

    test('reordering sets the day order and logs only the deliveries that moved', function () {
        $one = deliveryPreform('2026-11-12', ['delivery_position' => 1]);
        $two = deliveryPreform('2026-11-12', ['delivery_position' => 2]);
        $three = deliveryPreform('2026-11-12', ['delivery_position' => 3]);

        $this->actingAs(deliverySales())
            ->put(route('deliveries.reorder'), ['date' => '2026-11-12', 'ids' => [$three->id, $one->id, $two->id]])
            ->assertSessionHasNoErrors();

        expect($three->fresh()->delivery_position)->toBe(1)
            ->and($one->fresh()->delivery_position)->toBe(2)
            ->and($two->fresh()->delivery_position)->toBe(3);

        $entries = Activity::query()->where('event', 'updated')->where('subject_type', $one->getMorphClass())->get()->keyBy('subject_id');

        expect($entries)->toHaveCount(3)
            ->and($entries[$three->id]->attribute_changes['attributes']['delivery_position'])->toBe(1)
            ->and($entries[$three->id]->attribute_changes['old']['delivery_position'])->toBe(3);
    });

    test('an order that leaves out, repeats or adds a delivery is refused', function (callable $ids) {
        $one = deliveryPreform('2026-11-12', ['delivery_position' => 1]);
        $two = deliveryPreform('2026-11-12', ['delivery_position' => 2]);
        $otherDay = deliveryPreform('2026-11-13');

        $this->actingAs(deliverySales())
            ->put(route('deliveries.reorder'), ['date' => '2026-11-12', 'ids' => $ids($one, $two, $otherDay)])
            ->assertInertiaFlash('toast.message', __('deliveries.errors.out_of_date'));

        expect($one->fresh()->delivery_position)->toBe(1)
            ->and($two->fresh()->delivery_position)->toBe(2)
            ->and(Activity::query()->where('event', 'updated')->count())->toBe(0);
    })->with([
        'missing one' => [fn ($one, $two, $other) => [$two->id]],
        'repeated' => [fn ($one, $two, $other) => [$one->id, $one->id]],
        'from another day' => [fn ($one, $two, $other) => [$one->id, $other->id]],
    ]);

    test('the note is saved, can be cleared, and is logged', function () {
        $preform = deliveryPreform('2026-11-12');
        $sales = deliverySales();

        $this->actingAs($sales)->put(route('deliveries.note', $preform), ['note' => '  Third floor, no lift  '])->assertSessionHasNoErrors();
        expect($preform->fresh()->delivery_note)->toBe('Third floor, no lift');

        $entry = Activity::query()->where('subject_id', $preform->id)->where('event', 'updated')->sole();
        expect($entry->attribute_changes['attributes']['delivery_note'])->toBe('Third floor, no lift');

        $this->actingAs($sales)->put(route('deliveries.note', $preform), ['note' => ''])->assertSessionHasNoErrors();
        expect($preform->fresh()->delivery_note)->toBeNull();
    });

    test('mark delivered archives the preform and logs the status change with the note', function () {
        $preform = deliveryPreform('2026-11-12');

        $this->actingAs(deliverySales())
            ->post(route('deliveries.delivered', $preform), ['note' => 'Handed to the customer'])
            ->assertSessionHasNoErrors();

        $entry = Activity::query()->where('event', 'status_changed')->sole();

        expect($preform->fresh()->status)->toBe(PreformStatus::Archived)
            ->and($entry->properties['note'])->toBe('Handed to the customer')
            ->and($entry->attribute_changes['attributes']['preform_status'])->toBe('archived');

        $this->actingAs(deliverySales())->get(route('deliveries.index', ['date' => '2026-11-12']))
            ->assertInertia(fn (Assert $page) => $page->has('days.0.deliveries', 0));
    });

    test('postponing needs a note and makes the preform pending', function () {
        $preform = deliveryPreform('2026-11-12');
        $sales = deliverySales();

        $this->actingAs($sales)->post(route('deliveries.postpone', $preform), ['note' => ''])->assertSessionHasErrors('note');
        expect($preform->fresh()->status)->toBe(PreformStatus::Active);

        $this->actingAs($sales)->post(route('deliveries.postpone', $preform), ['note' => 'Customer is travelling'])->assertSessionHasNoErrors();

        $entry = Activity::query()->where('event', 'status_changed')->sole();

        expect($preform->fresh()->status)->toBe(PreformStatus::Pending)
            ->and($entry->properties['note'])->toBe('Customer is travelling');
    });
});

describe('permissions', function () {
    test('sales can view and edit, accounting only view, the factory nothing', function () {
        $preform = deliveryPreform('2026-11-12');
        $accounting = User::factory()->withRole(RoleName::Accounting)->create();

        $this->actingAs(deliverySales())->get(route('deliveries.index'))->assertOk();
        $this->actingAs($accounting)->get(route('deliveries.index'))->assertOk();
        $this->actingAs($accounting)->put(route('deliveries.reschedule', $preform), ['delivery_date' => '2026-11-20'])->assertForbidden();
        $this->actingAs($accounting)->put(route('deliveries.reorder'), ['date' => '2026-11-12', 'ids' => [$preform->id]])->assertForbidden();
        $this->actingAs(User::factory()->withRole(RoleName::Factory)->create())->get(route('deliveries.index'))->assertForbidden();

        expect($preform->fresh()->delivery_date->toDateString())->toBe('2026-11-12');
    });

    test('a user with only the delivery permissions works the schedule but sees no money', function () {
        $preform = deliveryPreform('2026-11-12', ['total' => '1000.00']);
        $driver = User::factory()->create();
        $driver->givePermissionTo(['deliveries.view', 'deliveries.update']);

        $response = $this->actingAs($driver)->get(route('deliveries.index', ['date' => '2026-11-12']));

        $response->assertInertia(fn (Assert $page) => $page->has('days.0.deliveries', 1)->where('shows_amounts', false));
        expect(json_encode($response->viewData('page')['props']['days']))->not->toContain('remaining');

        $this->actingAs($driver)->put(route('deliveries.reschedule', $preform), ['delivery_date' => '2026-11-14'])->assertSessionHasNoErrors();
        expect($preform->fresh()->delivery_date->toDateString())->toBe('2026-11-14');
    });

    test('sales gets the delivery edit permission by default, and the seeder keeps matrix edits', function () {
        expect(RoleName::Sales->defaultPermissions())->toContain(PermissionName::DeliveriesUpdate)
            ->and(RoleName::Accounting->defaultPermissions())->toContain(PermissionName::DeliveriesView)
            ->and(RoleName::Accounting->defaultPermissions())->not->toContain(PermissionName::DeliveriesUpdate);

        Role::findByName('sales')->revokePermissionTo('deliveries.update');
        $this->seed(RolesAndPermissionsSeeder::class);

        expect(Role::findByName('sales')->hasPermissionTo('deliveries.update'))->toBeFalse();
    });
});

describe('dashboard', function () {
    test('counts this week\'s active deliveries, Monday to Sunday', function () {
        deliveryPreform('2026-11-09');
        deliveryPreform('2026-11-15');
        deliveryPreform('2026-11-12', ['status' => PreformStatus::Pending]);
        deliveryPreform('2026-11-08');
        deliveryPreform('2026-11-16');

        $this->actingAs(deliverySales())->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page->where('stats.deliveries_this_week', 2));
    });

    test('a delivery-only user gets that figure and no preform figures; the factory gets none', function () {
        deliveryPreform('2026-11-12');
        $driver = User::factory()->create();
        $driver->givePermissionTo('deliveries.view');

        $this->actingAs($driver)->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page->where('stats.deliveries_this_week', 1)->missing('stats.open_preforms'));

        $this->actingAs(User::factory()->withRole(RoleName::Factory)->create())->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page->missing('stats.deliveries_this_week'));
    });
});
