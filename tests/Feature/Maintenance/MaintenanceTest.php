<?php

use App\Enums\MaintenanceStatus;
use App\Enums\RoleName;
use App\Models\Area;
use App\Models\Customer;
use App\Models\MaintenanceRequest;
use App\Models\Preform;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\UploadedFile;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->travelTo('2026-11-10 09:00:00');
});

function mtUser(RoleName $role = RoleName::Sales): User
{
    return User::factory()->withRole($role)->create();
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function mtPayload(Customer $customer, array $overrides = []): array
{
    return [
        'customer_id' => $customer->id,
        'preform_id' => null,
        'requested_on' => '2026-11-08',
        'visit_on' => null,
        'details' => 'Loose leg on the sofa',
        'handled_by' => 'Abu Ali',
        ...$overrides,
    ];
}

describe('taking a request', function () {
    test('sales takes a request for a customer, open until a visit is set', function () {
        $sales = mtUser();
        $customer = Customer::factory()->create();

        $this->actingAs($sales)
            ->post(route('maintenance.store'), mtPayload($customer))
            ->assertSessionHasNoErrors()
            ->assertInertiaFlash('toast.message', __('maintenance.toasts.created', ['name' => $customer->name]));

        $request = MaintenanceRequest::query()->sole();

        expect($request->customer_id)->toBe($customer->id)
            ->and($request->status)->toBe(MaintenanceStatus::Open)
            ->and($request->requested_on->toDateString())->toBe('2026-11-08')
            ->and($request->visit_on)->toBeNull()
            ->and($request->details)->toBe('Loose leg on the sofa')
            ->and($request->handled_by)->toBe('Abu Ali')
            ->and($request->created_by)->toBe($sales->id);
    });

    test('a visit date schedules it from the start', function () {
        $this->actingAs(mtUser())
            ->post(route('maintenance.store'), mtPayload(Customer::factory()->create(), ['visit_on' => '2026-11-14']))
            ->assertSessionHasNoErrors();

        expect(MaintenanceRequest::query()->sole()->status)->toBe(MaintenanceStatus::Scheduled);
    });

    test('can point at one of the customer\'s own preforms, and only theirs', function () {
        $customer = Customer::factory()->create();
        $own = Preform::factory()->create(['customer_id' => $customer->id]);
        $foreign = Preform::factory()->create();

        $this->actingAs(mtUser())
            ->post(route('maintenance.store'), mtPayload($customer, ['preform_id' => $foreign->id]))
            ->assertSessionHasErrors('preform_id');

        $this->actingAs(mtUser())
            ->post(route('maintenance.store'), mtPayload($customer, ['preform_id' => $own->id]))
            ->assertSessionHasNoErrors();

        expect(MaintenanceRequest::query()->sole()->preform_id)->toBe($own->id);
    });

    test('the preform picker can be limited to a customer', function () {
        $customer = Customer::factory()->create();
        $own = Preform::factory()->create(['customer_id' => $customer->id]);
        Preform::factory()->create();

        $this->actingAs(mtUser())
            ->getJson(route('preforms.search', ['customer' => $customer->id]))
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.id', $own->id);
    });

    test('needs a customer and details', function () {
        $customer = Customer::factory()->create();

        $this->actingAs(mtUser())->post(route('maintenance.store'), mtPayload($customer, ['customer_id' => null]))->assertSessionHasErrors('customer_id');
        $this->actingAs(mtUser())->post(route('maintenance.store'), mtPayload($customer, ['details' => '']))->assertSessionHasErrors('details');

        expect(MaintenanceRequest::query()->count())->toBe(0);
    });

    test('a visit may be dated before the request, which is often logged a day late', function () {
        $this->actingAs(mtUser())
            ->post(route('maintenance.store'), mtPayload(Customer::factory()->create(), ['visit_on' => '2026-11-07']))
            ->assertSessionHasNoErrors();

        $request = MaintenanceRequest::query()->latest('id')->firstOrFail();

        expect($request->requested_on->toDateString())->toBe('2026-11-08')
            ->and($request->visit_on->toDateString())->toBe('2026-11-07')
            ->and($request->status)->toBe(MaintenanceStatus::Scheduled);
    });

    test('an archived customer can not get a new request', function () {
        $customer = Customer::factory()->create();
        $customer->delete();

        $this->actingAs(mtUser())->post(route('maintenance.store'), mtPayload($customer))->assertSessionHasErrors('customer_id');
    });

    test('takes photos through the image pipeline and can remove them again', function () {
        $customer = Customer::factory()->create();

        $this->actingAs(mtUser())
            ->post(route('maintenance.store'), mtPayload($customer, ['images' => [
                UploadedFile::fake()->image('leg.jpg', 1200, 900),
                UploadedFile::fake()->image('seam.png', 800, 600),
            ]]))
            ->assertSessionHasNoErrors();

        $request = MaintenanceRequest::query()->sole();

        expect($request->getMedia('images'))->toHaveCount(2)
            ->and($request->getFirstMedia('images')->hasGeneratedConversion('thumb'))->toBeTrue();

        $this->actingAs(mtUser())
            ->get(route('maintenance.show', $request))
            ->assertInertia(fn (Assert $page) => $page->has('maintenance.images', 2)->where('maintenance.images.0.thumb', fn ($url) => str_starts_with($url, '/storage/')));

        $first = $request->getFirstMedia('images');

        $this->actingAs(mtUser(RoleName::Admin))
            ->put(route('maintenance.update', $request), mtPayload($customer, ['remove_images' => [$first->id]]))
            ->assertSessionHasNoErrors();

        expect($request->refresh()->getMedia('images'))->toHaveCount(1);
    });

    test('rejects files that are not photos', function () {
        $this->actingAs(mtUser())
            ->post(route('maintenance.store'), mtPayload(Customer::factory()->create(), ['images' => [UploadedFile::fake()->create('invoice.pdf', 100, 'application/pdf')]]))
            ->assertSessionHasErrors('images.0');
    });

    test('sales may view and create but not change, and accounting and the factory have no access', function () {
        $request = MaintenanceRequest::factory()->create();
        $sales = mtUser();

        $this->actingAs($sales)->get(route('maintenance.index'))->assertOk();
        $this->actingAs($sales)->put(route('maintenance.update', $request), mtPayload($request->customer))->assertForbidden();
        $this->actingAs($sales)->put(route('maintenance.status', $request), ['status' => 'scheduled', 'date' => '2026-11-12'])->assertForbidden();
        $this->actingAs($sales)->delete(route('maintenance.destroy', $request))->assertForbidden();

        foreach ([RoleName::Accounting, RoleName::Factory] as $role) {
            $this->actingAs(mtUser($role))->get(route('maintenance.index'))->assertForbidden();
            $this->actingAs(mtUser($role))->post(route('maintenance.store'), mtPayload($request->customer))->assertForbidden();
        }
    });
});

describe('editing a request', function () {
    test('an update is one entry; setting a visit date schedules an open request, clearing it opens it again', function () {
        $admin = mtUser(RoleName::Admin);
        $request = MaintenanceRequest::factory()->create(['details' => 'Old', 'requested_on' => '2026-11-08']);
        $payload = mtPayload($request->customer, ['details' => 'New', 'visit_on' => '2026-11-12']);

        $this->actingAs($admin)->put(route('maintenance.update', $request), $payload)->assertSessionHasNoErrors();

        $request->refresh();
        expect($request->status)->toBe(MaintenanceStatus::Scheduled)->and($request->visit_on->toDateString())->toBe('2026-11-12');

        $entry = Activity::query()->where('subject_type', $request->getMorphClass())->where('event', 'updated')->sole();

        expect($entry->attribute_changes['attributes']['details'])->toBe('New')
            ->and($entry->attribute_changes['old']['details'])->toBe('Old')
            ->and($entry->attribute_changes['attributes']['status'])->toBe('scheduled')
            ->and($entry->attribute_changes['old']['status'])->toBe('open');

        $this->actingAs($admin)->put(route('maintenance.update', $request), [...$payload, 'visit_on' => null])->assertSessionHasNoErrors();

        expect($request->refresh()->status)->toBe(MaintenanceStatus::Open)->and($request->visit_on)->toBeNull();
    });

    test('a finished request must be reopened before it can be edited', function () {
        $admin = mtUser(RoleName::Admin);

        foreach ([MaintenanceRequest::factory()->done()->create(), MaintenanceRequest::factory()->cancelled()->create()] as $request) {
            $this->actingAs($admin)
                ->put(route('maintenance.update', $request), mtPayload($request->customer, ['details' => 'Changed']))
                ->assertInertiaFlash('toast.message', __('maintenance.errors.read_only'));

            expect($request->refresh()->details)->not->toBe('Changed');
        }
    });
});

describe('statuses', function () {
    test('schedules a visit, then finishes it with a date and what was done, and logs each step', function () {
        $admin = mtUser(RoleName::Admin);
        $request = MaintenanceRequest::factory()->create(['requested_on' => '2026-11-08']);

        $this->actingAs($admin)
            ->put(route('maintenance.status', $request), ['status' => 'scheduled', 'date' => '2026-11-12'])
            ->assertSessionHasNoErrors();

        expect($request->refresh()->status)->toBe(MaintenanceStatus::Scheduled)->and($request->visit_on->toDateString())->toBe('2026-11-12');

        $this->actingAs($admin)
            ->put(route('maintenance.status', $request), ['status' => 'done', 'date' => '2026-11-10', 'note' => 'Replaced the leg'])
            ->assertSessionHasNoErrors();

        $request->refresh();

        expect($request->status)->toBe(MaintenanceStatus::Done)
            ->and($request->completed_on->toDateString())->toBe('2026-11-10')
            ->and($request->resolution_note)->toBe('Replaced the leg');

        $entries = Activity::query()->where('event', 'status_changed')->orderBy('id')->get();

        expect($entries)->toHaveCount(2)
            ->and($entries[1]->attribute_changes['attributes']['status'])->toBe('done')
            ->and($entries[1]->attribute_changes['old']['status'])->toBe('scheduled')
            ->and($entries[1]->properties['note'])->toBe('Replaced the leg');
    });

    test('finishing needs a date that is not in the future, and a note', function () {
        $admin = mtUser(RoleName::Admin);
        $request = MaintenanceRequest::factory()->create(['requested_on' => '2026-11-08']);

        $this->actingAs($admin)->put(route('maintenance.status', $request), ['status' => 'done', 'date' => '2026-11-11', 'note' => 'x'])->assertSessionHasErrors('date');
        $this->actingAs($admin)->put(route('maintenance.status', $request), ['status' => 'done', 'date' => '2026-11-09'])->assertSessionHasErrors('note');

        expect($request->refresh()->status)->toBe(MaintenanceStatus::Open);
    });

    test('a visit scheduled or a request finished from the status menu may be dated before the request', function () {
        $admin = mtUser(RoleName::Admin);
        $request = MaintenanceRequest::factory()->create(['requested_on' => '2026-11-08']);

        $this->actingAs($admin)
            ->put(route('maintenance.status', $request), ['status' => 'scheduled', 'date' => '2026-11-07'])
            ->assertSessionHasNoErrors();

        expect($request->refresh()->status)->toBe(MaintenanceStatus::Scheduled)
            ->and($request->visit_on->toDateString())->toBe('2026-11-07');

        $this->actingAs($admin)
            ->put(route('maintenance.status', $request), ['status' => 'done', 'date' => '2026-11-07', 'note' => 'Fixed'])
            ->assertSessionHasNoErrors();

        expect($request->refresh()->status)->toBe(MaintenanceStatus::Done)
            ->and($request->completed_on->toDateString())->toBe('2026-11-07');
    });

    test('scheduling needs a date; cancelling needs a reason and keeps the request on record', function () {
        $admin = mtUser(RoleName::Admin);
        $request = MaintenanceRequest::factory()->create();

        $this->actingAs($admin)->put(route('maintenance.status', $request), ['status' => 'scheduled'])->assertSessionHasErrors('date');
        $this->actingAs($admin)->put(route('maintenance.status', $request), ['status' => 'cancelled'])->assertSessionHasErrors('note');
        $this->actingAs($admin)->put(route('maintenance.status', $request), ['status' => 'cancelled', 'note' => 'Customer travelled'])->assertSessionHasNoErrors();

        $request->refresh();

        expect($request->status)->toBe(MaintenanceStatus::Cancelled)->and($request->cancel_reason)->toBe('Customer travelled')->and($request->trashed())->toBeFalse();
    });

    test('reopening clears the visit and the result (the log keeps them) and only works on a started request', function () {
        $admin = mtUser(RoleName::Admin);
        $done = MaintenanceRequest::factory()->done('2026-11-09')->create();
        $open = MaintenanceRequest::factory()->create();

        $this->actingAs($admin)->put(route('maintenance.status', $open), ['status' => 'open'])->assertSessionHasErrors(['status' => __('maintenance.errors.invalid_status_change')]);
        $this->actingAs($admin)->put(route('maintenance.status', $done), ['status' => 'open'])->assertSessionHasNoErrors();

        $done->refresh();

        expect($done->status)->toBe(MaintenanceStatus::Open)
            ->and($done->visit_on)->toBeNull()
            ->and($done->completed_on)->toBeNull()
            ->and($done->resolution_note)->toBeNull();

        $entry = Activity::query()->where('subject_id', $done->id)->where('event', 'status_changed')->sole();

        expect($entry->attribute_changes['old']['completed_on'])->toBe('2026-11-09');
    });

    test('a finished request can not be finished or scheduled again', function () {
        $admin = mtUser(RoleName::Admin);
        $done = MaintenanceRequest::factory()->done()->create();

        $this->actingAs($admin)->put(route('maintenance.status', $done), ['status' => 'scheduled', 'date' => '2026-11-12'])
            ->assertSessionHasErrors(['status' => __('maintenance.errors.invalid_status_change')]);
        $this->actingAs($admin)->put(route('maintenance.status', $done), ['status' => 'cancelled', 'note' => 'x'])
            ->assertSessionHasErrors(['status' => __('maintenance.errors.invalid_status_change')]);
    });
});

describe('the list', function () {
    test('shows open and scheduled requests by default, with the paper form\'s columns', function () {
        $area = Area::factory()->create(['name' => 'Achrafieh']);
        $customer = Customer::factory()->create(['name' => 'Rima Haddad', 'area_id' => $area->id]);
        $open = MaintenanceRequest::factory()->create(['customer_id' => $customer->id, 'requested_on' => '2026-11-05']);
        $scheduled = MaintenanceRequest::factory()->scheduled('2026-11-14')->create(['requested_on' => '2026-11-07']);
        MaintenanceRequest::factory()->done()->create();
        MaintenanceRequest::factory()->cancelled()->create();

        $this->actingAs(mtUser())
            ->get(route('maintenance.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('maintenance/index')
                ->where('table.filters.status', 'unfinished')
                ->has('requests.data', 2)
                ->where('requests.data.0.id', $scheduled->id)
                ->where('requests.data.1.id', $open->id)
                ->where('requests.data.1.customer.name', 'Rima Haddad')
                ->where('requests.data.1.customer.area', 'Achrafieh')
                ->where('requests.data.1.customer.phone.value', $customer->phone)
                ->where('requests.data.1.requested_on', '2026-11-05')
                ->where('requests.data.0.visit_on', '2026-11-14'));
    });

    test('filters by status, area and request date', function () {
        $achrafieh = Area::factory()->create();
        $hamra = Area::factory()->create();
        $a = MaintenanceRequest::factory()->create(['customer_id' => Customer::factory()->create(['area_id' => $achrafieh->id]), 'requested_on' => '2026-11-02']);
        $b = MaintenanceRequest::factory()->done()->create(['customer_id' => Customer::factory()->create(['area_id' => $hamra->id]), 'requested_on' => '2026-11-06']);

        $get = fn (array $filter) => $this->actingAs(mtUser())->get(route('maintenance.index', ['filter' => $filter]));

        $get(['status' => 'done'])->assertInertia(fn (Assert $page) => $page->has('requests.data', 1)->where('requests.data.0.id', $b->id));
        $get(['status' => 'all'])->assertInertia(fn (Assert $page) => $page->has('requests.data', 2));
        $get(['status' => 'all', 'area' => (string) $achrafieh->id])->assertInertia(fn (Assert $page) => $page->has('requests.data', 1)->where('requests.data.0.id', $a->id));
        $get(['status' => 'all', 'from' => '2026-11-05', 'to' => '2026-11-10'])->assertInertia(fn (Assert $page) => $page->has('requests.data', 1)->where('requests.data.0.id', $b->id));
    });

    test('searches the customer\'s name and phone, and the details', function () {
        $customer = Customer::factory()->create(['name' => 'Rima Haddad', 'phone' => '03123456']);
        $match = MaintenanceRequest::factory()->create(['customer_id' => $customer->id, 'details' => 'Drawer stuck']);
        MaintenanceRequest::factory()->create(['details' => 'Torn fabric']);

        foreach (['Rima', '03123456', 'drawer'] as $term) {
            $this->actingAs(mtUser())
                ->get(route('maintenance.index', ['search' => $term]))
                ->assertInertia(fn (Assert $page) => $page->has('requests.data', 1)->where('requests.data.0.id', $match->id));
        }
    });

    test('archived requests are hidden, and only people who may delete can list them', function () {
        $request = MaintenanceRequest::factory()->create();
        $request->delete();

        $this->actingAs(mtUser())->get(route('maintenance.index', ['filter' => ['status' => 'all']]))
            ->assertInertia(fn (Assert $page) => $page->has('requests.data', 0));
        $this->actingAs(mtUser())->get(route('maintenance.index', ['filter' => ['status' => 'archived']]))
            ->assertInertia(fn (Assert $page) => $page->has('requests.data', 0));
        $this->actingAs(mtUser(RoleName::Admin))->get(route('maintenance.index', ['filter' => ['status' => 'archived']]))
            ->assertInertia(fn (Assert $page) => $page->has('requests.data', 1));

        $this->actingAs(mtUser())->get(route('maintenance.show', $request))->assertNotFound();
        $this->actingAs(mtUser(RoleName::Admin))->get(route('maintenance.show', $request))->assertOk();
    });

    test('the detail page shows the customer, the original preform and the history', function () {
        $customer = Customer::factory()->create();
        $preform = Preform::factory()->create(['customer_id' => $customer->id]);
        $request = MaintenanceRequest::factory()->create(['customer_id' => $customer->id, 'preform_id' => $preform->id]);

        $this->actingAs(mtUser())
            ->get(route('maintenance.show', $request))
            ->assertInertia(fn (Assert $page) => $page
                ->component('maintenance/show')
                ->where('maintenance.customer.name', $customer->name)
                ->where('maintenance.preform.number', $preform->number)
                ->where('maintenance.editable', true));
    });
});

describe('links', function () {
    test('the customer page lists their requests under the Maintenance tab', function () {
        $customer = Customer::factory()->create();
        $mine = MaintenanceRequest::factory()->create(['customer_id' => $customer->id]);
        MaintenanceRequest::factory()->create();

        $this->actingAs(mtUser())
            ->get(route('customers.show', $customer))
            ->assertInertia(fn (Assert $page) => $page->loadDeferredProps(fn (Assert $reload) => $reload
                ->has('maintenance', 1)
                ->where('maintenance.0.id', $mine->id)));
    });

    test('the preform page lists the requests for that sale', function () {
        $customer = Customer::factory()->create();
        $preform = Preform::factory()->create(['customer_id' => $customer->id]);
        $linked = MaintenanceRequest::factory()->create(['customer_id' => $customer->id, 'preform_id' => $preform->id]);
        MaintenanceRequest::factory()->create(['customer_id' => $customer->id]);

        $this->actingAs(mtUser())
            ->get(route('preforms.show', $preform))
            ->assertInertia(fn (Assert $page) => $page->loadDeferredProps(fn (Assert $reload) => $reload
                ->has('maintenance', 1)
                ->where('maintenance.0.id', $linked->id)));
    });

    test('people without maintenance.view get no requests on those pages', function () {
        $customer = Customer::factory()->create();
        MaintenanceRequest::factory()->create(['customer_id' => $customer->id]);

        $this->actingAs(mtUser(RoleName::Accounting))
            ->get(route('customers.show', $customer))
            ->assertInertia(fn (Assert $page) => $page->loadDeferredProps(fn (Assert $reload) => $reload->has('maintenance', 0)));
    });

    test('a customer with requests can not be deleted for good', function () {
        $request = MaintenanceRequest::factory()->create();

        expect($request->customer->hasLinkedData())->toBeTrue();
    });

    test('the customer picker is open to people who take requests', function () {
        $sales = mtUser();
        $sales->syncPermissions(['maintenance.create']);

        $this->actingAs($sales)->getJson(route('customers.search'))->assertOk();
    });
});

describe('archiving', function () {
    test('Delete archives a request, it can be restored, and only an admin deletes it for good', function () {
        $admin = mtUser(RoleName::Admin);
        $request = MaintenanceRequest::factory()->create();

        $this->actingAs($admin)->delete(route('maintenance.destroy', $request))->assertSessionHasNoErrors();
        expect(MaintenanceRequest::query()->count())->toBe(0);

        $this->actingAs($admin)->put(route('maintenance.restore', $request))->assertSessionHasNoErrors();
        expect(MaintenanceRequest::query()->count())->toBe(1);

        $this->actingAs($admin)->delete(route('maintenance.force-delete', $request))
            ->assertInertiaFlash('toast.message', __('common.archive_first'));

        $this->actingAs($admin)->delete(route('maintenance.destroy', $request));
        $this->actingAs(mtUser())->delete(route('maintenance.force-delete', $request))->assertForbidden();
        $this->actingAs($admin)->delete(route('maintenance.force-delete', $request))->assertSessionHasNoErrors();

        expect(MaintenanceRequest::withTrashed()->count())->toBe(0);
    });
});
