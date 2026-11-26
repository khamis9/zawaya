<?php

use App\Models\User;
use Illuminate\Support\Facades\Auth;

test('"Remember me" keeps a device signed in for 30 days', function () {
    $this->freezeSecond();
    $user = User::factory()->create();

    $response = $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password', 'remember' => 'on']);

    $cookie = $response->getCookie(Auth::guard('web')->getRecallerName(), decrypt: false);

    expect($cookie)->not->toBeNull()
        ->and($cookie->getExpiresTime())->toBe(now()->addDays(30)->getTimestamp());
});

test('signing in without it sets no such cookie', function () {
    $user = User::factory()->create();

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
        ->assertCookieMissing(Auth::guard('web')->getRecallerName());
});
