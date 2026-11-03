<?php

use App\Enums\Locale;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('pages render left-to-right in english by default', function () {
    $this->get(route('login'))
        ->assertOk()
        ->assertSee('<html lang="en" dir="ltr"', false)
        ->assertInertia(fn (Assert $page) => $page
            ->where('locale', 'en')
            ->where('direction', 'ltr')
            ->where('translations', fn ($translations) => $translations['login.submit'] === 'Log in'),
        );
});

test('guests can switch the login page to arabic', function () {
    $this->from(route('login'))
        ->put(route('locale.update'), ['locale' => 'ar'])
        ->assertRedirect(route('login'));

    $this->get(route('login'))
        ->assertSee('<html lang="ar" dir="rtl"', false)
        ->assertInertia(fn (Assert $page) => $page
            ->where('locale', 'ar')
            ->where('direction', 'rtl')
            ->where('translations', fn ($translations) => $translations['login.submit'] === 'تسجيل الدخول'),
        );
});

test('users keep their language preference across sessions', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->from(route('dashboard'))
        ->put(route('locale.update'), ['locale' => 'ar'])
        ->assertRedirect(route('dashboard'));

    expect($user->refresh()->locale)->toBe(Locale::Ar);

    $this->flushSession();

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertSee('<html lang="ar" dir="rtl"', false);
});

test('server validation messages follow the user language', function () {
    $user = User::factory()->arabic()->create();

    $this->actingAs($user)
        ->from(route('profile.edit'))
        ->patch(route('profile.update'), ['name' => '', 'email' => $user->email])
        ->assertSessionHasErrors(['name' => 'حقل الاسم مطلوب.']);
});

test('unsupported languages are rejected', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->from(route('dashboard'))
        ->put(route('locale.update'), ['locale' => 'fr'])
        ->assertSessionHasErrors('locale');

    expect($user->refresh()->locale)->toBe(Locale::En);
});
