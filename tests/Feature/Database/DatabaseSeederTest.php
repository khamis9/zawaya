<?php

use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Models\Area;
use App\Models\Customer;
use App\Models\User;
use Database\Seeders\AdminUserSeeder;
use Database\Seeders\DemoSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;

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

test('once an administrator exists, later deploys seed without the credentials in .env', function () {
    $this->seed();
    config(['zawaya.admin.email' => null, 'zawaya.admin.password' => null]);

    $this->seed();

    expect(User::query()->sole()->hasRole(RoleName::Admin))->toBeTrue();
});

test('a weak first administrator password is refused in production', function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    config(['zawaya.admin.password' => 'password']);
    // The app's rules, as AppServiceProvider sets them for production (without the online leak check).
    Password::defaults(fn () => Password::min(12)->mixedCase()->letters()->numbers()->symbols());

    expect(fn () => app(AdminUserSeeder::class)->run())->toThrow(RuntimeException::class, 'ADMIN_PASSWORD is too weak');

    expect(User::query()->count())->toBe(0);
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
        [PermissionName::ProductionOrdersView, PermissionName::ModelsView],
        [PermissionName::ProductionOrdersUpdate, PermissionName::PreformsView, PermissionName::ModelsUpdate],
    ],
]);

test('seeding a database creates no areas', function () {
    $this->seed();

    expect(Area::query()->count())->toBe(0);
});

test('seeding leaves existing areas alone', function () {
    Area::factory()->create(['name' => 'Hamra']);

    $this->seed();

    expect(Area::query()->pluck('name')->all())->toBe(['Hamra']);
});

test('the demo data refuses to load outside the local environment', function () {
    $this->seed(RolesAndPermissionsSeeder::class);

    $this->seed(DemoSeeder::class);

    expect(User::query()->count())->toBe(0)
        ->and(Customer::query()->count())->toBe(0);
});
