<?php

use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Hash;

beforeEach(function () {
    config([
        'zawaya.admin.name' => 'Zawaya Owner',
        'zawaya.admin.email' => 'Owner@Zawaya.test',
        'zawaya.admin.password' => 'a-strong-secret',
    ]);
});

test('seeding creates the administrator from the environment credentials', function () {
    $this->seed();

    $admin = User::query()->sole();

    expect($admin->email)->toBe('owner@zawaya.test')
        ->and($admin->name)->toBe('Zawaya Owner')
        ->and(Hash::check('a-strong-secret', $admin->password))->toBeTrue()
        ->and($admin->email_verified_at)->not->toBeNull()
        ->and($admin->hasRole(RoleName::Admin))->toBeTrue();
});

test('the seeded administrator can sign in', function () {
    $this->seed();

    $this->post(route('login.store'), [
        'email' => 'owner@zawaya.test',
        'password' => 'a-strong-secret',
    ])->assertRedirect(route('dashboard', absolute: false));

    $this->assertAuthenticated();
});

test('seeding again keeps one administrator and does not reset a changed password', function () {
    $this->seed();
    User::query()->sole()->update(['password' => 'changed-in-the-app']);

    $this->seed();

    $admin = User::query()->sole();

    expect(Hash::check('changed-in-the-app', $admin->password))->toBeTrue();
});

test('seeding stops with a clear message when the admin credentials are missing', function () {
    config(['zawaya.admin.email' => null, 'zawaya.admin.password' => null]);

    expect(fn () => $this->seed())->toThrow(RuntimeException::class, 'ADMIN_EMAIL and ADMIN_PASSWORD');

    expect(User::query()->count())->toBe(0);
});

test('every role is seeded with its default permissions', function (RoleName $role, array $allowed, array $denied) {
    $this->seed(RolesAndPermissionsSeeder::class);

    $user = User::factory()->withRole($role)->create();

    foreach ($allowed as $permission) {
        expect($user->can($permission->value))->toBeTrue("{$role->value} should have {$permission->value}");
    }

    foreach ($denied as $permission) {
        expect($user->can($permission->value))->toBeFalse("{$role->value} should not have {$permission->value}");
    }
})->with([
    'admin' => [
        RoleName::Admin,
        PermissionName::cases(),
        [],
    ],
    'sales' => [
        RoleName::Sales,
        [PermissionName::PreformsCreate, PermissionName::ProductionOrdersCreate, PermissionName::CustomersUpdate, PermissionName::ModelsView],
        [PermissionName::ModelsViewCost, PermissionName::CustomerAccountsView, PermissionName::UsersView, PermissionName::PreformsDelete],
    ],
    'accounting' => [
        RoleName::Accounting,
        [PermissionName::CustomerAccountsCreate, PermissionName::SupplierOrdersCreate, PermissionName::PreformsView],
        [PermissionName::PreformsCreate, PermissionName::ModelsViewCost, PermissionName::UsersView],
    ],
    'factory' => [
        RoleName::Factory,
        [PermissionName::ProductionOrdersView],
        [PermissionName::ProductionOrdersUpdate, PermissionName::PreformsView, PermissionName::ModelsView],
    ],
]);
