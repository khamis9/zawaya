<?php

use App\Enums\RoleName;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    // Test-only routes inside the web group, so errors carry the session and locale.
    Route::middleware('web')->group(function () {
        Route::get('/_test/error/{status}', fn (int $status) => abort($status));
        Route::get('/_test/exception', fn () => throw new RuntimeException('Boom'));
    });
});

test('unknown pages render the branded 404 page', function () {
    $this->get('/no-such-page')
        ->assertNotFound()
        ->assertSee('<html lang="en" dir="ltr"', false)
        ->assertInertia(fn (Assert $page) => $page
            ->component('errors/error')
            ->where('status', 404)
            ->where('auth.user', null)
            ->where('translations', fn ($translations) => $translations['errors.404.title'] === "We couldn't find that page"),
        );
});

test('error pages follow the guest language in arabic', function () {
    $this->withSession(['locale' => 'ar'])
        ->get('/no-such-page')
        ->assertNotFound()
        ->assertSee('<html lang="ar" dir="rtl"', false)
        ->assertInertia(fn (Assert $page) => $page
            ->component('errors/error')
            ->where('locale', 'ar')
            ->where('translations', fn ($translations) => $translations['errors.404.title'] === 'لم نجد هذه الصفحة'),
        );
});

test('signed-in users see the forbidden page in their own language', function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $user = User::factory()->withRole(RoleName::Sales)->arabic()->create();

    $this->actingAs($user)
        ->get(route('admin.users.index'))
        ->assertForbidden()
        ->assertInertia(fn (Assert $page) => $page
            ->component('errors/error')
            ->where('status', 403)
            ->where('auth.user.id', $user->id)
            ->where('locale', 'ar')
            ->where('translations', fn ($translations) => $translations['errors.403.title'] === 'لا تملك صلاحية الوصول إلى هذه الصفحة'),
        );
});

test('branded pages keep their status code', function (int $status) {
    config(['app.debug' => false]);

    $this->get("/_test/error/{$status}")
        ->assertStatus($status)
        ->assertInertia(fn (Assert $page) => $page
            ->component('errors/error')
            ->where('status', $status),
        );
})->with([
    'forbidden' => 403,
    'not found' => 404,
    'page expired' => 419,
    'too many requests' => 429,
    'server error' => 500,
    'maintenance' => 503,
]);

test('inertia visits receive the error page as an inertia response', function () {
    $version = app(HandleInertiaRequests::class)->version(request());

    $this->get('/no-such-page', [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => (string) $version,
        'X-Requested-With' => 'XMLHttpRequest',
    ])
        ->assertNotFound()
        ->assertHeader('X-Inertia', 'true')
        ->assertJsonPath('component', 'errors/error')
        ->assertJsonPath('props.status', 404);
});

test('unexpected exceptions render the branded 500 page when debug is off', function () {
    config(['app.debug' => false]);

    $this->get('/_test/exception')
        ->assertInternalServerError()
        ->assertInertia(fn (Assert $page) => $page->component('errors/error')->where('status', 500));
});

test('the detailed exception page is kept while debugging', function () {
    config(['app.debug' => true]);

    $this->get('/_test/exception')
        ->assertInternalServerError()
        ->assertSee('Boom')
        ->assertDontSee('id="app"', false);
});

test('json clients still receive json errors', function () {
    $this->getJson('/no-such-page')
        ->assertNotFound()
        ->assertHeaderMissing('X-Inertia')
        ->assertJsonStructure(['message']);
});

test('other statuses keep laravel default handling', function () {
    $this->get('/_test/error/402')
        ->assertStatus(402)
        ->assertDontSee('id="app"', false);
});

test('a record id that is not a number is a 404, not a database error', function (string $url) {
    $this->seed(RolesAndPermissionsSeeder::class);
    config(['app.debug' => false]);

    $this->actingAs(User::factory()->withRole(RoleName::Admin)->create())
        ->get($url)
        ->assertNotFound();
})->with([
    '/preforms/abc',
    '/customers/1abc',
    '/print/preforms/abc',
    '/preforms/999999999999999999999',
]);
