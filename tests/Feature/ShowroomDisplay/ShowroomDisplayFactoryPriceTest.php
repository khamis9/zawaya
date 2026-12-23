<?php

use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Models\ShowroomDisplayItem;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;

test('the factory role never sees a showroom price, and money permissions cannot be given to it', function () {
    $this->seed(RolesAndPermissionsSeeder::class);

    $factory = User::factory()->withRole(RoleName::Factory)->create();
    $factory->givePermissionTo(PermissionName::ShowroomDisplayView->value);

    $item = ShowroomDisplayItem::factory()->create(['price' => '4321.00']);
    $this->actingAs(User::factory()->withRole(RoleName::Sales)->create())
        ->put(route('showroom-display.update', $item), [
            'furniture_model_id' => $item->furniture_model_id,
            'sale_unit' => 'set',
            'pieces' => [],
            'price' => '4999.00',
            'displayed_on' => $item->displayed_on->toDateString(),
        ])->assertSessionHasNoErrors();

    $this->actingAs($factory->fresh())
        ->get(route('showroom-display.index'))
        ->assertInertia(fn (Assert $page) => $page->missing('items.0.price'));

    $this->actingAs($factory->fresh())
        ->get(route('showroom-display.index', ['sort' => 'price']))
        ->assertInertia(fn (Assert $page) => $page->where('table.sort', 'displayed'));

    $this->actingAs($factory->fresh())
        ->get(route('showroom-display.show', $item))
        ->assertInertia(fn (Assert $page) => $page
            ->missing('item.price')
            ->loadDeferredProps(fn (Assert $reload) => $reload->where('activity', fn ($entries): bool => ! str_contains(json_encode($entries), 'price'))));

    $this->actingAs($factory->fresh())->get(route('print.showroom-price-list'))->assertForbidden();
    $this->actingAs($factory->fresh())->get(route('print.showroom-price-list', ['format' => 'pdf']))->assertForbidden();

    $this->actingAs(User::factory()->withRole(RoleName::Admin)->create())
        ->put(route('admin.roles.update', Role::findByName(RoleName::Factory->value)), ['permissions' => ['production_orders.view', 'models.update']])
        ->assertSessionHasErrors('permissions');

    expect(Role::findByName(RoleName::Factory->value)->permissions->pluck('name')->all())->not->toContain('models.update');
});
