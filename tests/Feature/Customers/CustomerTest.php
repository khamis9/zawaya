<?php

use App\Enums\CustomerType;
use App\Enums\RoleName;
use App\Models\Area;
use App\Models\Customer;
use App\Models\SupplierOrder;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
});

/**
 * A complete, valid customer payload.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function customerPayload(array $overrides = []): array
{
    return [
        'name' => 'Rami Haddad',
        'phone' => '03 123 456',
        'phone_secondary' => null,
        'area_id' => Area::factory()->create()->id,
        'address' => 'Sursock Street, Blue building',
        'floor' => '3',
        'type' => 'retail',
        'company_name' => null,
        'notes' => null,
        ...$overrides,
    ];
}

describe('store', function () {
    test('sales creates a customer with normalized phones and their name as creator', function () {
        $seller = User::factory()->withRole(RoleName::Sales)->create();

        $this->actingAs($seller)
            ->from(route('customers.index'))
            ->post(route('customers.store'), customerPayload([
                'phone' => '+961 3 123 456',
                'phone_secondary' => '٧١ ٢٣٤ ٥٦٧',
                'type' => 'wholesale',
                'company_name' => 'Cedar Interiors',
            ]))
            ->assertRedirect(route('customers.index'))
            ->assertInertiaFlash('saved.customer.phone.display', '03 123 456')
            ->assertInertiaFlash('toast.message', __('customers.toasts.created', ['name' => 'Rami Haddad']));

        $customer = Customer::query()->sole();

        expect($customer->phone)->toBe('03123456')
            ->and($customer->phone_secondary)->toBe('71234567')
            ->and($customer->type)->toBe(CustomerType::Wholesale)
            ->and($customer->created_by)->toBe($seller->id)
            ->and(Activity::query()->where('subject_id', $customer->id)->where('event', 'created')->exists())->toBeTrue();
    });

    test('requires a name, a phone, an area and a type', function () {
        $this->actingAs(User::factory()->withRole(RoleName::Sales)->create())
            ->post(route('customers.store'), [])
            ->assertSessionHasErrors(['name', 'phone', 'area_id', 'type']);
    });

    test('rejects a phone number that is not valid', function () {
        $this->actingAs(User::factory()->withRole(RoleName::Sales)->create())
            ->post(route('customers.store'), customerPayload(['phone' => '123']))
            ->assertSessionHasErrors(['phone' => __('phone.invalid')]);
    });

    test('rejects a second phone equal to the first', function () {
        $this->actingAs(User::factory()->withRole(RoleName::Sales)->create())
            ->post(route('customers.store'), customerPayload(['phone' => '03123456', 'phone_secondary' => '+9613123456']))
            ->assertSessionHasErrors(['phone_secondary' => __('customers.same_phone_twice')]);
    });

    test('warns when the phone already belongs to another customer', function (string $existingColumn) {
        Customer::factory()->create(['name' => 'Maya Khoury', $existingColumn => '03123456']);

        $this->actingAs(User::factory()->withRole(RoleName::Sales)->create())
            ->post(route('customers.store'), customerPayload(['phone' => '3 123 456']))
            ->assertSessionHasErrors(['phone' => __('customers.duplicate_phone', ['name' => 'Maya Khoury'])]);

        expect(Customer::query()->count())->toBe(1);
    })->with(['as primary phone' => 'phone', 'as second phone' => 'phone_secondary']);

    test('saves a shared phone once the user confirms', function () {
        Customer::factory()->create(['phone' => '03123456']);

        $this->actingAs(User::factory()->withRole(RoleName::Sales)->create())
            ->post(route('customers.store'), customerPayload(['phone' => '03123456', 'allow_duplicate_phone' => true]))
            ->assertSessionHasNoErrors();

        expect(Customer::query()->where('phone', '03123456')->count())->toBe(2);
    });

    test('roles that may only view customers cannot create them', function () {
        $this->actingAs(User::factory()->withRole(RoleName::Accounting)->create())
            ->post(route('customers.store'), customerPayload())
            ->assertForbidden();
    });
});

describe('phone check', function () {
    test('lists other customers using a number, leaving out the one being edited', function () {
        $editing = Customer::factory()->create(['phone' => '03123456']);
        $relative = Customer::factory()->create(['name' => 'Nour Haddad', 'phone_secondary' => '03123456']);

        $this->actingAs(User::factory()->withRole(RoleName::Sales)->create())
            ->getJson(route('customers.phone-check', ['phone' => '+961 3 123 456', 'ignore' => $editing->id]))
            ->assertOk()
            ->assertExactJson(['matches' => [[
                'id' => $relative->id,
                'name' => 'Nour Haddad',
                'archived' => false,
                'url' => route('customers.show', $relative),
                'can_restore' => false,
            ]]]);
    });

    test('also finds archived customers, offering sales a restore instead of a link', function () {
        $archived = Customer::factory()->create(['name' => 'Maya Khoury', 'phone' => '03123456']);
        $archived->delete();

        $this->actingAs(User::factory()->withRole(RoleName::Sales)->create())
            ->getJson(route('customers.phone-check', ['phone' => '03 123 456']))
            ->assertExactJson(['matches' => [[
                'id' => $archived->id,
                'name' => 'Maya Khoury',
                'archived' => true,
                'url' => null,
                'can_restore' => true,
            ]]]);

        $this->actingAs(User::factory()->withRole(RoleName::Admin)->create())
            ->getJson(route('customers.phone-check', ['phone' => '03 123 456']))
            ->assertJsonPath('matches.0.url', route('customers.show', $archived));
    });
});

describe('archived duplicates', function () {
    test('saving warns that the number belongs to an archived customer', function () {
        $archived = Customer::factory()->create(['name' => 'Maya Khoury', 'phone' => '03123456']);
        $archived->delete();

        $this->actingAs(User::factory()->withRole(RoleName::Sales)->create())
            ->post(route('customers.store'), customerPayload(['phone' => '03123456']))
            ->assertSessionHasErrors(['phone' => __('customers.duplicate_phone_archived', ['name' => 'Maya Khoury'])]);
    });

    test('sales restores the archived customer and lands on their page', function () {
        $archived = Customer::factory()->create();
        $archived->delete();

        $this->actingAs(User::factory()->withRole(RoleName::Sales)->create())
            ->put(route('customers.restore', $archived))
            ->assertRedirect(route('customers.show', $archived));

        expect($archived->fresh()->trashed())->toBeFalse();
    });

    test('from the customer picker, the restored customer comes back to the form', function () {
        $archived = Customer::factory()->create(['name' => 'Maya Khoury']);
        $archived->delete();

        $this->actingAs(User::factory()->withRole(RoleName::Sales)->create())
            ->from(route('customers.index'))
            ->put(route('customers.restore', ['customer' => $archived, 'stay' => 1]))
            ->assertRedirect(route('customers.index'))
            ->assertInertiaFlash('saved.customer.name', 'Maya Khoury');
    });

    test('roles that may neither create nor archive customers cannot restore them', function () {
        $archived = Customer::factory()->create();
        $archived->delete();

        $this->actingAs(User::factory()->withRole(RoleName::Accounting)->create())
            ->put(route('customers.restore', $archived))
            ->assertForbidden();
    });
});

describe('update', function () {
    test('records each changed field with its old and new value', function () {
        $customer = Customer::factory()->create(['phone' => '03123456', 'floor' => '2']);

        $this->actingAs(User::factory()->withRole(RoleName::Sales)->create())
            ->put(route('customers.update', $customer), customerPayload([
                'name' => $customer->name,
                'phone' => '71 999 888',
                'area_id' => $customer->area_id,
                'address' => $customer->address,
                'floor' => '2',
            ]))
            ->assertSessionHasNoErrors();

        $entry = Activity::query()->where('subject_id', $customer->id)->where('event', 'updated')->sole();

        expect($entry->attribute_changes->toArray())->toBe([
            'attributes' => ['phone' => '71999888'],
            'old' => ['phone' => '03123456'],
        ]);
    });

    test('a customer may keep their own phone number', function () {
        $customer = Customer::factory()->create(['phone' => '03123456']);

        $this->actingAs(User::factory()->withRole(RoleName::Sales)->create())
            ->put(route('customers.update', $customer), customerPayload(['phone' => '03 123 456', 'area_id' => $customer->area_id]))
            ->assertSessionHasNoErrors();
    });
});

describe('show', function () {
    test('shows the customer with its activity loaded afterwards', function () {
        $customer = Customer::factory()->create();

        $this->actingAs(User::factory()->withRole(RoleName::Accounting)->create())
            ->get(route('customers.show', $customer))
            ->assertInertia(fn (Assert $page) => $page
                ->component('customers/show')
                ->where('customer.id', $customer->id)
                ->where('customer.phone.whatsapp', 'https://wa.me/961'.ltrim($customer->phone, '0'))
                ->missing('activity')
                ->loadDeferredProps(fn (Assert $reload) => $reload->has('activity', 1)));
    });

    test('an archived customer is hidden from roles that cannot delete', function () {
        $customer = Customer::factory()->create();
        $customer->delete();

        $this->actingAs(User::factory()->withRole(RoleName::Sales)->create())
            ->get(route('customers.show', $customer))
            ->assertNotFound();

        $this->actingAs(User::factory()->withRole(RoleName::Admin)->create())
            ->get(route('customers.show', $customer))
            ->assertOk();
    });
});

describe('archive, restore and delete', function () {
    test('sales cannot archive a customer', function () {
        $customer = Customer::factory()->create();

        $this->actingAs(User::factory()->withRole(RoleName::Sales)->create())
            ->delete(route('customers.destroy', $customer))
            ->assertForbidden();

        expect($customer->fresh()->trashed())->toBeFalse();
    });

    test('an administrator archives and restores a customer', function () {
        $admin = User::factory()->withRole(RoleName::Admin)->create();
        $customer = Customer::factory()->create();

        $this->actingAs($admin)->delete(route('customers.destroy', $customer));
        expect($customer->fresh()->trashed())->toBeTrue();

        $this->actingAs($admin)->put(route('customers.restore', $customer));
        expect($customer->fresh()->trashed())->toBeFalse();
    });

    test('a customer must be archived before being deleted permanently', function () {
        $customer = Customer::factory()->create();

        $this->actingAs(User::factory()->withRole(RoleName::Admin)->create())
            ->delete(route('customers.force-delete', $customer))
            ->assertInertiaFlash('toast.message', __('common.archive_first'));

        expect(Customer::withTrashed()->find($customer->id))->not->toBeNull();
    });

    test('a customer with only a supplier order is refused with a message, not a database error', function () {
        $customer = Customer::factory()->create();
        SupplierOrder::factory()->create(['customer_id' => $customer->id]);
        $customer->delete();

        $this->actingAs(User::factory()->withRole(RoleName::Admin)->create())
            ->delete(route('customers.force-delete', $customer))
            ->assertInertiaFlash('toast.message', __('customers.errors.has_linked_data'));

        expect(Customer::withTrashed()->find($customer->id))->not->toBeNull();
    });

    test('an administrator deletes an archived customer permanently', function () {
        $customer = Customer::factory()->create();
        $customer->delete();

        $this->actingAs(User::factory()->withRole(RoleName::Admin)->create())
            ->delete(route('customers.force-delete', $customer))
            ->assertRedirect(route('customers.index', ['filter' => ['status' => 'archived']]));

        expect(Customer::withTrashed()->find($customer->id))->toBeNull();
    });
});
