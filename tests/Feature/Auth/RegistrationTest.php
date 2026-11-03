<?php

use Illuminate\Routing\Route as RouteDefinition;
use Illuminate\Support\Facades\Route;
use Laravel\Fortify\Features;

test('the registration page does not exist', function () {
    $this->get('/register')->assertNotFound();
});

test('accounts cannot be self-registered', function () {
    $this->post('/register', [
        'name' => 'Walk-in Visitor',
        'email' => 'visitor@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
    ])->assertNotFound();

    $this->assertGuest();
    $this->assertDatabaseMissing('users', ['email' => 'visitor@example.com']);
});

test('passkey sign-in is not offered', function () {
    expect(Features::enabled(Features::passkeys()))->toBeFalse();

    $passkeyRoutes = collect(Route::getRoutes()->getRoutes())
        ->filter(fn (RouteDefinition $route) => str_contains($route->uri(), 'passkey'));

    expect($passkeyRoutes)->toBeEmpty();
});
