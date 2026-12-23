<?php

use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
});

test('lists every role with its permissions, the admin role locked', function () {
    $this->actingAs(User::factory()->withRole(RoleName::Admin)->create())
        ->get(route('admin.roles.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/roles/index')
            ->has('roles', 4)
            ->where('roles.0.name', 'admin')
            ->where('roles.0.locked', true)
            ->where('roles.0.permissions', PermissionName::values())
            ->where('roles.3.name', 'factory')
            ->where('roles.3.permissions', ['production_orders.view', 'warehouse.view', 'models.view'])
            ->where('permissions', PermissionName::values()));
});

test('an administrator changes what a role can do, and the change applies at once', function () {
    $admin = User::factory()->withRole(RoleName::Admin)->create();
    $factoryWorker = User::factory()->withRole(RoleName::Factory)->create();
    $role = Role::findByName(RoleName::Factory->value);

    // Load (and cache) the role's permissions before the change.
    $this->actingAs($factoryWorker)->get(route('customers.index'))->assertForbidden();

    $this->actingAs($admin)
        ->put(route('admin.roles.update', $role), [
            'permissions' => ['production_orders.view', 'customers.view'],
        ])
        ->assertInertiaFlash('toast.message', __('roles.toasts.updated', ['role' => __('roles.factory')]));

    $this->actingAs($factoryWorker->fresh())->get(route('customers.index'))->assertOk();
});

test('a permission change is recorded with the old and new lists', function () {
    $role = Role::findByName(RoleName::Factory->value);

    $this->actingAs(User::factory()->withRole(RoleName::Admin)->create())
        ->put(route('admin.roles.update', $role), ['permissions' => ['customers.view', 'production_orders.view']]);

    $entry = Activity::query()->where('log_name', 'roles')->sole();

    expect($entry->subject_id)->toBe($role->id)
        ->and($entry->attribute_changes->toArray())->toBe([
            'attributes' => ['permissions' => ['customers.view', 'production_orders.view']],
            'old' => ['permissions' => ['models.view', 'production_orders.view', 'warehouse.view']],
        ]);
});

test('the administrator role cannot be edited', function () {
    $admin = User::factory()->withRole(RoleName::Admin)->create();

    $this->actingAs($admin)
        ->put(route('admin.roles.update', Role::findByName(RoleName::Admin->value)), ['permissions' => []])
        ->assertForbidden();

    expect(Role::findByName(RoleName::Admin->value)->permissions)->toHaveCount(count(PermissionName::cases()));
});

test('unknown permissions are rejected', function () {
    $this->actingAs(User::factory()->withRole(RoleName::Admin)->create())
        ->put(route('admin.roles.update', Role::findByName(RoleName::Sales->value)), [
            'permissions' => ['customers.view', 'everything.manage'],
        ])
        ->assertSessionHasErrors('permissions.1');
});

test('roles without the users permission cannot change the matrix', function () {
    $this->actingAs(User::factory()->withRole(RoleName::Sales)->create())
        ->put(route('admin.roles.update', Role::findByName(RoleName::Sales->value)), ['permissions' => []])
        ->assertForbidden();
});

test('only an administrator edits the matrix, a user manager sees it read-only', function () {
    // A sales employee given the whole users module through the matrix.
    $manager = User::factory()->withRole(RoleName::Sales)->create();
    $manager->givePermissionTo([PermissionName::UsersView->value, PermissionName::UsersUpdate->value]);
    $sales = Role::findByName(RoleName::Sales->value);
    $before = $sales->permissions->pluck('name')->sort()->values()->all();

    $this->actingAs($manager)
        ->get(route('admin.roles.index'))
        ->assertInertia(fn (Assert $page) => $page->where('editable', false));

    // Granting their own role costs and money is refused.
    $this->actingAs($manager)
        ->put(route('admin.roles.update', $sales), [
            'permissions' => [...$before, PermissionName::ModelsViewCost->value, PermissionName::CustomerAccountsView->value],
        ])
        ->assertForbidden();

    expect($sales->fresh()->permissions->pluck('name')->sort()->values()->all())->toBe($before)
        ->and(Activity::query()->where('log_name', 'roles')->exists())->toBeFalse();

    $this->actingAs(User::factory()->withRole(RoleName::Admin)->create())
        ->get(route('admin.roles.index'))
        ->assertInertia(fn (Assert $page) => $page->where('editable', true));
});

test('seeding again keeps the permissions an administrator changed', function () {
    $role = Role::findByName(RoleName::Sales->value);
    $role->syncPermissions([PermissionName::CustomersView->value]);

    $this->seed(RolesAndPermissionsSeeder::class);

    expect($role->fresh()->permissions->pluck('name')->all())->toBe(['customers.view']);
});

test('seeding again grants newly added permissions by default without undoing edits', function () {
    // As if the showroom display permissions shipped after an admin edited the matrix.
    Permission::query()->where('name', 'like', 'showroom_display.%')->delete();
    $sales = Role::findByName(RoleName::Sales->value);
    $sales->revokePermissionTo(PermissionName::CustomersUpdate->value);

    $this->seed(RolesAndPermissionsSeeder::class);

    $sales = $sales->fresh();
    $accounting = Role::findByName(RoleName::Accounting->value);
    $factory = Role::findByName(RoleName::Factory->value);

    expect($sales->hasPermissionTo(PermissionName::ShowroomDisplayCreate->value))->toBeTrue()
        ->and($sales->hasPermissionTo(PermissionName::ShowroomDisplayDelete->value))->toBeFalse()
        ->and($sales->hasPermissionTo(PermissionName::CustomersUpdate->value))->toBeFalse()
        ->and($accounting->hasPermissionTo(PermissionName::ShowroomDisplayView->value))->toBeTrue()
        ->and($accounting->hasPermissionTo(PermissionName::ShowroomDisplayCreate->value))->toBeFalse()
        ->and($factory->hasPermissionTo(PermissionName::ShowroomDisplayView->value))->toBeFalse();
});
