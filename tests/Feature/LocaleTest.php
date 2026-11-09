<?php

use App\Enums\Locale;
use App\Enums\RoleName;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\HandleLocale;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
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

/**
 * An Inertia visit as the browser makes it, telling the server which
 * translations it already holds.
 *
 * @return array<string, string>
 */
function inertiaVisit(string $heldTranslations): array
{
    return [
        'X-Inertia' => 'true',
        'X-Requested-With' => 'XMLHttpRequest',
        'X-Inertia-Version' => (string) app(HandleInertiaRequests::class)->version(request()),
        'X-Inertia-Except-Once-Props' => $heldTranslations,
    ];
}

test('a visit right after switching to arabic gets arabic props and translations', function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $user = User::factory()->withRole(RoleName::Admin)->create();

    $this->actingAs($user)
        ->from(route('dashboard'))
        ->put(route('locale.update'), ['locale' => 'ar'])
        ->assertRedirect(route('dashboard'));

    // The browser still holds the English translations when it asks (a stale tab,
    // or a visit started before the switch finished): it must still get Arabic.
    $stale = $this->actingAs($user->fresh())
        ->get(route('customers.index'), inertiaVisit('translations.en,uploads'))
        ->assertOk()
        ->assertHeader('Content-Language', 'ar');

    expect($stale->json('props.locale'))->toBe('ar')
        ->and($stale->json('props.direction'))->toBe('rtl')
        ->and($stale->json('props.translations')['modules.customers.title'])->toBe('الزبائن')
        ->and($stale->json('onceProps'))->toHaveKey('translations.ar');

    // Holding the Arabic ones, the server leaves them out but says which it means.
    $held = $this->actingAs($user->fresh())
        ->get(route('customers.index'), inertiaVisit('translations.ar,uploads'));

    expect($held->json('props.locale'))->toBe('ar')
        ->and($held->json('props'))->not->toHaveKey('translations')
        ->and($held->json('onceProps'))->toHaveKey('translations.ar');
});

test('switching back to english makes the very next visit english', function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $user = User::factory()->arabic()->withRole(RoleName::Admin)->create();

    $this->actingAs($user)->from(route('dashboard'))->put(route('locale.update'), ['locale' => 'en']);

    $visit = $this->actingAs($user->fresh())
        ->get(route('customers.index'), inertiaVisit('translations.ar,uploads'))
        ->assertHeader('Content-Language', 'en');

    expect($visit->json('props.locale'))->toBe('en')
        ->and($visit->json('props.direction'))->toBe('ltr')
        ->and($visit->json('props.translations')['modules.customers.title'])->toBe('Customers');
});

test('the session follows the saved language of a signed-in user', function () {
    $user = User::factory()->arabic()->create();

    $this->withSession([HandleLocale::SESSION_KEY => 'en'])
        ->actingAs($user)
        ->get(route('dashboard'))
        ->assertSee('<html lang="ar" dir="rtl"', false)
        ->assertSessionHas(HandleLocale::SESSION_KEY, 'ar');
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
