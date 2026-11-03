<?php

use App\Enums\RoleName;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
});

test('the styleguide is hidden outside the local environment', function () {
    $this->actingAs(User::factory()->withRole(RoleName::Admin)->create())
        ->get(route('styleguide'))
        ->assertNotFound();
});

test('administrators can open the styleguide locally', function () {
    app()->detectEnvironment(fn () => 'local');

    $this->actingAs(User::factory()->withRole(RoleName::Admin)->create())
        ->get(route('styleguide'))
        ->assertOk();
});

test('other roles cannot open the styleguide locally', function () {
    app()->detectEnvironment(fn () => 'local');

    $this->actingAs(User::factory()->withRole(RoleName::Sales)->create())
        ->get(route('styleguide'))
        ->assertForbidden();
});
