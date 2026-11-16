<?php

use App\Enums\RoleName;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
});

dataset('module routes', [
    'preforms' => 'preforms.index',
    'production orders' => 'production-orders.index',
    'showroom orders log' => 'showroom-orders.index',
    'delivery schedule' => 'deliveries.index',
    'warehouse' => 'warehouse.index',
    'supplier orders' => 'supplier-orders.index',
    'maintenance' => 'maintenance.index',
    'customer accounts' => 'customer-accounts.index',
    'models & prices' => 'models.index',
    'showroom display' => 'showroom-display.index',
    'customers' => 'customers.index',
    'suppliers' => 'suppliers.index',
    'users & roles' => 'admin.users.index',
    'system settings' => 'admin.settings.index',
]);

test('guests are sent to the login page', function (string $route) {
    $this->get(route($route))->assertRedirect(route('login'));
})->with('module routes');

test('users without a role are forbidden from every module', function (string $route) {
    $this->actingAs(User::factory()->create())
        ->get(route($route))
        ->assertForbidden();
})->with('module routes');

test('administrators can open every module', function (string $route) {
    $this->actingAs(User::factory()->withRole(RoleName::Admin)->create())
        ->get(route($route))
        ->assertOk();
})->with('module routes');

test('roles can open the modules they are granted', function (RoleName $role, string $route) {
    $this->actingAs(User::factory()->withRole($role)->create())
        ->get(route($route))
        ->assertOk();
})->with([
    'sales on preforms' => [RoleName::Sales, 'preforms.index'],
    'sales on customers' => [RoleName::Sales, 'customers.index'],
    'accounting on customer accounts' => [RoleName::Accounting, 'customer-accounts.index'],
    'accounting on supplier orders' => [RoleName::Accounting, 'supplier-orders.index'],
    'factory on production orders' => [RoleName::Factory, 'production-orders.index'],
    'sales on showroom display' => [RoleName::Sales, 'showroom-display.index'],
    'accounting on showroom display' => [RoleName::Accounting, 'showroom-display.index'],
    'sales on the showroom orders log' => [RoleName::Sales, 'showroom-orders.index'],
    'sales on the delivery schedule' => [RoleName::Sales, 'deliveries.index'],
    'accounting on the delivery schedule' => [RoleName::Accounting, 'deliveries.index'],
    'sales on the warehouse' => [RoleName::Sales, 'warehouse.index'],
    'accounting on the warehouse' => [RoleName::Accounting, 'warehouse.index'],
    'the factory on the warehouse' => [RoleName::Factory, 'warehouse.index'],
    'sales on ready stock' => [RoleName::Sales, 'warehouse.stock.index'],
    'the factory on ready stock' => [RoleName::Factory, 'warehouse.stock.index'],
    'sales on maintenance' => [RoleName::Sales, 'maintenance.index'],
]);

test('non-admin roles cannot reach admin-only pages', function (RoleName $role, string $route) {
    $this->actingAs(User::factory()->withRole($role)->create())
        ->get(route($route))
        ->assertForbidden();
})->with([
    'sales on users & roles' => [RoleName::Sales, 'admin.users.index'],
    'sales on system settings' => [RoleName::Sales, 'admin.settings.index'],
    'accounting on users & roles' => [RoleName::Accounting, 'admin.users.index'],
    'factory on system settings' => [RoleName::Factory, 'admin.settings.index'],
]);

test('roles cannot reach modules outside their permissions', function (RoleName $role, string $route) {
    $this->actingAs(User::factory()->withRole($role)->create())
        ->get(route($route))
        ->assertForbidden();
})->with([
    'factory on preforms' => [RoleName::Factory, 'preforms.index'],
    'sales on customer accounts' => [RoleName::Sales, 'customer-accounts.index'],
    'accounting on production orders' => [RoleName::Accounting, 'production-orders.index'],
    'factory on showroom display' => [RoleName::Factory, 'showroom-display.index'],
    'accounting on maintenance' => [RoleName::Accounting, 'maintenance.index'],
    'factory on maintenance' => [RoleName::Factory, 'maintenance.index'],
    'factory on models & prices' => [RoleName::Factory, 'models.index'],
    'factory on the delivery schedule' => [RoleName::Factory, 'deliveries.index'],
    'accounting on the showroom orders log' => [RoleName::Accounting, 'showroom-orders.index'],
]);

test('the navigation only lists permissions the user holds', function () {
    $this->actingAs(User::factory()->withRole(RoleName::Factory)->create())
        ->get(route('dashboard'))
        ->assertInertia(fn ($page) => $page
            ->where('auth.roles', ['factory'])
            ->where('auth.permissions', ['production_orders.view', 'warehouse.view']),
        );
});
