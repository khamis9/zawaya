<?php

use App\Enums\RoleName;
use App\Models\Area;
use App\Models\Customer;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
});

test('finds customers by phone however the number is typed', function (string $term) {
    Customer::factory()->create(['name' => 'Rami Haddad', 'phone' => '03123456']);
    Customer::factory()->create(['name' => 'Other Person', 'phone' => '71999888']);

    $this->actingAs(User::factory()->withRole(RoleName::Sales)->create())
        ->get(route('customers.index', ['search' => $term]))
        ->assertInertia(fn (Assert $page) => $page
            ->has('customers.data', 1)
            ->where('customers.data.0.name', 'Rami Haddad'));
})->with([
    'spaced' => '03 123 456',
    'partial' => '123 45',
    'international' => '+961 3 123 456',
]);

test('finds Arabic names whatever variant of a letter is typed', function (string $term) {
    Customer::factory()->create(['name' => 'أحمد الأيوبي']);
    Customer::factory()->create(['name' => 'فاطمة حمدان']);

    $this->actingAs(User::factory()->withRole(RoleName::Sales)->create())
        ->get(route('customers.index', ['search' => $term]))
        ->assertInertia(fn (Assert $page) => $page
            ->has('customers.data', 1)
            ->where('customers.data.0.name', 'أحمد الأيوبي'));
})->with([
    'plain alef' => 'احمد',
    'with diacritics' => 'أَحمد',
    'second name' => 'الايوبي',
]);

test('treats LIKE wildcards in the search as plain text', function () {
    Customer::factory()->create(['name' => 'Rami Haddad']);

    $this->actingAs(User::factory()->withRole(RoleName::Sales)->create())
        ->get(route('customers.index', ['search' => '%']))
        ->assertInertia(fn (Assert $page) => $page->has('customers.data', 0));
});

test('filters customers by type and by area', function () {
    $achrafieh = Area::factory()->create(['name' => 'Achrafieh']);
    Customer::factory()->wholesale()->create(['name' => 'Wholesale in Achrafieh', 'area_id' => $achrafieh->id]);
    Customer::factory()->retail()->create(['name' => 'Retail in Achrafieh', 'area_id' => $achrafieh->id]);
    Customer::factory()->wholesale()->create(['name' => 'Wholesale elsewhere']);

    $this->actingAs(User::factory()->withRole(RoleName::Sales)->create())
        ->get(route('customers.index', ['filter' => ['type' => 'wholesale', 'area' => $achrafieh->id]]))
        ->assertInertia(fn (Assert $page) => $page
            ->has('customers.data', 1)
            ->where('customers.data.0.name', 'Wholesale in Achrafieh')
            ->where('table.filters', ['type' => 'wholesale', 'area' => (string) $achrafieh->id]));
});

test('sorts by the requested column and direction', function () {
    Customer::factory()->create(['name' => 'Bassam']);
    Customer::factory()->create(['name' => 'Adel']);
    Customer::factory()->create(['name' => 'Carla']);

    $this->actingAs(User::factory()->withRole(RoleName::Sales)->create())
        ->get(route('customers.index', ['sort' => 'name', 'direction' => 'desc']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('customers.data.0.name', 'Carla')
            ->where('customers.data.2.name', 'Adel')
            ->where('table.sort', 'name')
            ->where('table.direction', 'desc'));
});

test('ignores unknown sorts, filters and page sizes', function () {
    $this->freezeTime();
    Customer::factory()->create(['name' => 'Older', 'created_at' => now()->subDay()]);
    Customer::factory()->create(['name' => 'Newer']);

    $this->actingAs(User::factory()->withRole(RoleName::Sales)->create())
        ->get(route('customers.index', [
            'sort' => 'password',
            'direction' => 'sideways',
            'filter' => ['type' => 'vip', 'owner' => '1'],
            'per_page' => 1000,
        ]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('customers.data', 2)
            ->where('customers.data.0.name', 'Newer')
            ->where('table.sort', 'created')
            ->where('table.direction', 'desc')
            ->where('table.filters', [])
            ->where('table.per_page', 25));
});

test('paginates and keeps the query string in the page links', function () {
    Customer::factory()->count(12)->wholesale()->create();

    $this->actingAs(User::factory()->withRole(RoleName::Sales)->create())
        ->get(route('customers.index', ['per_page' => 10, 'page' => 2, 'filter' => ['type' => 'wholesale']]))
        ->assertInertia(fn (Assert $page) => $page
            ->has('customers.data', 2)
            ->where('customers.meta.total', 12)
            ->where('customers.meta.current_page', 2)
            ->where('customers.links.prev', fn (string $url) => str_contains(urldecode($url), 'filter[type]=wholesale')));
});

test('archived customers only appear under the archived filter, for those who may delete', function () {
    Customer::factory()->create(['name' => 'Current']);
    Customer::factory()->create(['name' => 'Archived'])->delete();

    $this->actingAs(User::factory()->withRole(RoleName::Admin)->create())
        ->get(route('customers.index', ['filter' => ['status' => 'archived']]))
        ->assertInertia(fn (Assert $page) => $page
            ->has('customers.data', 1)
            ->where('customers.data.0.name', 'Archived'));

    $this->actingAs(User::factory()->withRole(RoleName::Sales)->create())
        ->get(route('customers.index', ['filter' => ['status' => 'archived']]))
        ->assertInertia(fn (Assert $page) => $page
            ->has('customers.data', 1)
            ->where('customers.data.0.name', 'Current'));
});

test('the picker search returns matching customers as JSON', function () {
    Customer::factory()->create(['name' => 'Rami Haddad', 'phone' => '03123456']);
    Customer::factory()->create(['name' => 'Other Person']);

    $this->actingAs(User::factory()->withRole(RoleName::Sales)->create())
        ->getJson(route('customers.search', ['q' => '03 123']))
        ->assertOk()
        ->assertJsonCount(1)
        ->assertJsonPath('0.name', 'Rami Haddad')
        ->assertJsonPath('0.phone.display', '03 123 456');
});
