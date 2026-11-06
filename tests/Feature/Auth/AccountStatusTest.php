<?php

use App\Enums\RoleName;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
});

test('a deactivated user cannot sign in and is told why', function () {
    $user = User::factory()->withRole(RoleName::Sales)->inactive()->create();

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
        ->assertSessionHasErrors(['email' => __('login.account_disabled')]);

    $this->assertGuest();
});

test('the disabled-account message follows the language of the request', function () {
    $user = User::factory()->withRole(RoleName::Sales)->inactive()->create();

    $this->withSession(['locale' => 'ar'])
        ->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
        ->assertSessionHasErrors(['email' => 'هذا الحساب معطّل. اطلب من المسؤول إعادة تفعيله.']);
});

test('a wrong password on a deactivated account does not reveal its status', function () {
    $user = User::factory()->withRole(RoleName::Sales)->inactive()->create();

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'wrong-password'])
        ->assertSessionHasErrors(['email' => __('auth.failed')]);
});

test('a user deactivated while signed in is signed out on the next request', function () {
    $user = User::factory()->withRole(RoleName::Sales)->create();
    $this->actingAs($user)->get(route('dashboard'))->assertOk();

    $user->update(['is_active' => false]);

    $this->get(route('dashboard'))
        ->assertRedirect(route('login'))
        ->assertSessionHasErrors(['email' => __('login.account_disabled')]);

    $this->assertGuest();
});

test('signing in records the time of the login', function () {
    $this->freezeTime();
    $user = User::factory()->withRole(RoleName::Sales)->create(['last_login_at' => null]);

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password']);

    expect($user->fresh()->last_login_at?->toDateTimeString())->toBe(now()->toDateTimeString());
});
