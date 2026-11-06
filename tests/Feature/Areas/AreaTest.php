<?php

use App\Enums\RoleName;
use App\Models\Area;
use App\Models\Customer;
use App\Models\Supplier;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
});

describe('inline add', function () {
    test('sales adds a missing area while filling a form', function () {
        $this->actingAs(User::factory()->withRole(RoleName::Sales)->create())
            ->postJson(route('areas.store'), ['name' => '  Mar Mikhael '])
            ->assertCreated()
            ->assertJsonPath('name', 'Mar Mikhael');

        expect(Area::query()->where('name', 'Mar Mikhael')->exists())->toBeTrue();
    });

    test('returns the existing area instead of a duplicate', function (string $existing, string $typed) {
        $area = Area::factory()->create(['name' => $existing]);

        $this->actingAs(User::factory()->withRole(RoleName::Sales)->create())
            ->postJson(route('areas.store'), ['name' => $typed])
            ->assertOk()
            ->assertJsonPath('id', $area->id);

        expect(Area::query()->count())->toBe(1);
    })->with([
        'different case' => ['Achrafieh', 'ACHRAFIEH'],
        'Arabic letter variants' => ['الأشرفية', 'الاشرفيه'],
    ]);

    test('roles without the areas permission cannot add areas', function () {
        $this->actingAs(User::factory()->withRole(RoleName::Accounting)->create())
            ->postJson(route('areas.store'), ['name' => 'Mar Mikhael'])
            ->assertForbidden();
    });

    test('searches areas by part of their name', function () {
        Area::factory()->create(['name' => 'Achrafieh']);
        Area::factory()->create(['name' => 'Hamra']);

        $this->actingAs(User::factory()->withRole(RoleName::Factory)->create())
            ->getJson(route('areas.search', ['q' => 'chraf']))
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.name', 'Achrafieh');
    });
});

describe('management', function () {
    test('the settings page lists areas with how many records use them', function () {
        $area = Area::factory()->create(['name' => 'Hamra']);
        Customer::factory()->count(2)->create(['area_id' => $area->id]);
        Customer::factory()->create(['area_id' => $area->id])->delete();

        $this->actingAs(User::factory()->withRole(RoleName::Admin)->create())
            ->get(route('admin.settings.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/settings/index')
                ->where('areas.0.name', 'Hamra')
                ->where('areas.0.customers_count', 3)
                ->where('areas.0.suppliers_count', 0));
    });

    test('an administrator renames an area', function () {
        $area = Area::factory()->create(['name' => 'Ashrafieh']);

        $this->actingAs(User::factory()->withRole(RoleName::Admin)->create())
            ->put(route('areas.update', $area), ['name' => 'Achrafieh'])
            ->assertSessionHasNoErrors();

        expect($area->fresh()->name)->toBe('Achrafieh');
    });

    test('renaming to the name of another area is refused', function () {
        Area::factory()->create(['name' => 'Hamra']);
        $area = Area::factory()->create(['name' => 'Hamraa']);

        $this->actingAs(User::factory()->withRole(RoleName::Admin)->create())
            ->put(route('areas.update', $area), ['name' => 'hamra'])
            ->assertSessionHasErrors(['name' => __('areas.name_taken')]);
    });

    test('merging moves every customer and supplier, archived ones included', function () {
        $duplicate = Area::factory()->create(['name' => 'Ashrafieh']);
        $target = Area::factory()->create(['name' => 'Achrafieh']);
        $customer = Customer::factory()->create(['area_id' => $duplicate->id]);
        $archived = Customer::factory()->create(['area_id' => $duplicate->id]);
        $archived->delete();
        $supplier = Supplier::factory()->create(['area_id' => $duplicate->id]);

        $this->actingAs(User::factory()->withRole(RoleName::Admin)->create())
            ->post(route('areas.merge', $duplicate), ['target_id' => $target->id])
            ->assertInertiaFlash('toast.message', __('areas.toasts.merged', ['from' => 'Ashrafieh', 'to' => 'Achrafieh']));

        expect(Area::query()->find($duplicate->id))->toBeNull()
            ->and($customer->fresh()->area_id)->toBe($target->id)
            ->and(Customer::withTrashed()->find($archived->id)->area_id)->toBe($target->id)
            ->and($supplier->fresh()->area_id)->toBe($target->id);

        $entry = Activity::query()->where('event', 'merged')->sole();

        expect($entry->subject_id)->toBe($target->id)
            ->and($entry->properties->only(['from', 'customers', 'suppliers'])->all())
            ->toBe(['from' => 'Ashrafieh', 'customers' => 2, 'suppliers' => 1]);
    });

    test('an area cannot be merged into itself', function () {
        $area = Area::factory()->create();

        $this->actingAs(User::factory()->withRole(RoleName::Admin)->create())
            ->post(route('areas.merge', $area), ['target_id' => $area->id])
            ->assertSessionHasErrors('target_id');
    });

    test('an unused area is deleted', function () {
        $area = Area::factory()->create();

        $this->actingAs(User::factory()->withRole(RoleName::Admin)->create())
            ->delete(route('areas.destroy', $area));

        expect(Area::query()->find($area->id))->toBeNull();
    });

    test('an area still in use is kept', function () {
        $area = Area::factory()->create(['name' => 'Hamra']);
        Customer::factory()->create(['area_id' => $area->id])->delete();

        $this->actingAs(User::factory()->withRole(RoleName::Admin)->create())
            ->delete(route('areas.destroy', $area))
            ->assertInertiaFlash('toast.message', __('areas.errors.in_use', ['name' => 'Hamra']));

        expect(Area::query()->find($area->id))->not->toBeNull();
    });

    test('sales cannot rename, merge or delete areas', function () {
        $area = Area::factory()->create();
        $seller = User::factory()->withRole(RoleName::Sales)->create();

        $this->actingAs($seller)->put(route('areas.update', $area), ['name' => 'Renamed'])->assertForbidden();
        $this->actingAs($seller)->delete(route('areas.destroy', $area))->assertForbidden();
    });
});
