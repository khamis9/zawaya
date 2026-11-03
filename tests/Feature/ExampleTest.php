<?php

use App\Models\User;

test('guests visiting the root url are sent to the login page', function () {
    $this->get(route('home'))->assertRedirect(route('login'));
});

test('signed-in users visiting the root url are sent to the dashboard', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('home'))
        ->assertRedirect(route('dashboard'));
});
