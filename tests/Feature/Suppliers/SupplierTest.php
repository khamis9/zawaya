<?php

use App\Enums\ProductCategory;
use App\Enums\RoleName;
use App\Models\Supplier;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
});

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function supplierPayload(array $overrides = []): array
{
    return [
        'name' => 'Bekaa Timber',
        'contact_person' => 'Antoine Maalouf',
        'phone' => '08 123 456',
        'phone_secondary' => null,
        'area_id' => null,
        'address' => null,
        'categories' => ['living_rooms', 'other'],
        'categories_note' => 'Hinges and rails',
        'notes' => null,
        'is_active' => true,
        ...$overrides,
    ];
}

describe('store and update', function () {
    test('an administrator creates a supplier with its categories', function () {
        $this->actingAs(User::factory()->withRole(RoleName::Admin)->create())
            ->post(route('suppliers.store'), supplierPayload())
            ->assertSessionHasNoErrors()
            ->assertInertiaFlash('saved.supplier.categories', ['living_rooms', 'other']);

        $supplier = Supplier::query()->sole();

        expect($supplier->phone)->toBe('08123456')
            ->and($supplier->categories->all())->toBe([ProductCategory::LivingRooms, ProductCategory::Other])
            ->and($supplier->categories_note)->toBe('Hinges and rails');
    });

    test('rejects unknown and repeated categories', function () {
        $this->actingAs(User::factory()->withRole(RoleName::Admin)->create())
            ->post(route('suppliers.store'), supplierPayload(['categories' => ['sofas', 'tables', 'tables']]))
            ->assertSessionHasErrors(['categories.0', 'categories.1', 'categories.2']);
    });

    test('requires a name, a phone and the active flag', function () {
        $this->actingAs(User::factory()->withRole(RoleName::Admin)->create())
            ->post(route('suppliers.store'), ['categories' => []])
            ->assertSessionHasErrors(['name', 'phone', 'is_active']);
    });

    test('marking a supplier inactive is recorded in its activity', function () {
        $supplier = Supplier::factory()->create();

        $this->actingAs(User::factory()->withRole(RoleName::Admin)->create())
            ->put(route('suppliers.update', $supplier), supplierPayload([
                'name' => $supplier->name,
                'contact_person' => $supplier->contact_person,
                'phone' => $supplier->phone,
                'area_id' => $supplier->area_id,
                'address' => $supplier->address,
                'categories' => $supplier->categories->map->value->all(),
                'categories_note' => $supplier->categories_note,
                'notes' => $supplier->notes,
                'is_active' => false,
            ]))
            ->assertSessionHasNoErrors();

        $entry = Activity::query()->where('subject_id', $supplier->id)->where('log_name', 'suppliers')->where('event', 'updated')->sole();

        expect($supplier->fresh()->is_active)->toBeFalse()
            ->and($entry->attribute_changes->toArray())->toBe([
                'attributes' => ['is_active' => false],
                'old' => ['is_active' => true],
            ]);
    });

    test('accounting can view suppliers but not create or edit them', function () {
        $accountant = User::factory()->withRole(RoleName::Accounting)->create();
        $supplier = Supplier::factory()->create();

        $this->actingAs($accountant)->get(route('suppliers.show', $supplier))->assertOk();
        $this->actingAs($accountant)->post(route('suppliers.store'), supplierPayload())->assertForbidden();
        $this->actingAs($accountant)->put(route('suppliers.update', $supplier), supplierPayload())->assertForbidden();
    });
});

describe('index', function () {
    test('filters suppliers by category and status', function () {
        Supplier::factory()->supplying([ProductCategory::Curtains])->create(['name' => 'Curtains, active']);
        Supplier::factory()->supplying([ProductCategory::Curtains])->inactive()->create(['name' => 'Curtains, inactive']);
        Supplier::factory()->supplying([ProductCategory::Kitchens])->create(['name' => 'Kitchens, active']);

        $this->actingAs(User::factory()->withRole(RoleName::Admin)->create())
            ->get(route('suppliers.index', ['filter' => ['category' => 'curtains', 'status' => 'active']]))
            ->assertInertia(fn (Assert $page) => $page
                ->component('suppliers/index')
                ->has('suppliers.data', 1)
                ->where('suppliers.data.0.name', 'Curtains, active'));
    });

    test('finds a supplier by its contact person', function () {
        Supplier::factory()->create(['name' => 'Bekaa Timber', 'contact_person' => 'Antoine Maalouf']);
        Supplier::factory()->create(['name' => 'Zahle Marble', 'contact_person' => 'Fouad Skaff']);

        $this->actingAs(User::factory()->withRole(RoleName::Admin)->create())
            ->get(route('suppliers.index', ['search' => 'maalouf']))
            ->assertInertia(fn (Assert $page) => $page
                ->has('suppliers.data', 1)
                ->where('suppliers.data.0.name', 'Bekaa Timber'));
    });
});

describe('archive and delete', function () {
    test('an administrator archives, restores and finally deletes a supplier', function () {
        $admin = User::factory()->withRole(RoleName::Admin)->create();
        $supplier = Supplier::factory()->create();

        $this->actingAs($admin)->delete(route('suppliers.destroy', $supplier));
        expect($supplier->fresh()->trashed())->toBeTrue();

        $this->actingAs($admin)->put(route('suppliers.restore', $supplier));
        expect($supplier->fresh()->trashed())->toBeFalse();

        $this->actingAs($admin)
            ->delete(route('suppliers.force-delete', $supplier))
            ->assertInertiaFlash('toast.message', __('common.archive_first'));

        $supplier->delete();
        $this->actingAs($admin)->delete(route('suppliers.force-delete', $supplier));

        expect(Supplier::withTrashed()->find($supplier->id))->toBeNull();
    });

    test('accounting cannot archive suppliers', function () {
        $supplier = Supplier::factory()->create();

        $this->actingAs(User::factory()->withRole(RoleName::Accounting)->create())
            ->delete(route('suppliers.destroy', $supplier))
            ->assertForbidden();
    });
});
