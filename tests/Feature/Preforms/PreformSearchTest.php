<?php

use App\Enums\RoleName;
use App\Models\Customer;
use App\Models\Preform;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
});

/**
 * The ids of the preforms the list shows for a search (and optionally a status).
 *
 * @param  array<string, mixed>  $query
 * @return list<int>
 */
function searchedPreformIds(object $test, string $search, array $query = []): array
{
    $user = User::factory()->withRole(RoleName::Sales)->create();
    $ids = [];

    $test->actingAs($user)
        ->get(route('preforms.index', ['search' => $search, ...$query]))
        ->assertOk()
        ->assertInertia(function (Assert $page) use (&$ids) {
            $ids = collect($page->toArray()['props']['preforms']['data'])->pluck('id')->all();

            return $page;
        });

    return $ids;
}

describe('searching the preforms list by customer', function () {
    test('it matches English names partially, in any case and in any word order', function (string $term) {
        $match = Preform::factory()->for(Customer::factory()->create(['name' => 'Rami Haddad']))->create();
        Preform::factory()->for(Customer::factory()->create(['name' => 'Nadia Khoury']))->create();

        expect(searchedPreformIds($this, $term))->toBe([$match->id]);
    })->with([
        'first name' => ['rami'],
        'last name' => ['HADDAD'],
        'a piece of a word' => ['hadd'],
        'both words' => ['rami haddad'],
        'words reversed' => ['haddad rami'],
    ]);

    test('it matches Arabic names, ignoring letter variants and diacritics', function (string $term) {
        $match = Preform::factory()->for(Customer::factory()->create(['name' => 'أحمد الأيوبي']))->create();
        Preform::factory()->for(Customer::factory()->create(['name' => 'نادية خوري']))->create();

        expect(searchedPreformIds($this, $term))->toBe([$match->id]);
    })->with([
        'with alef hamza' => ['أحمد'],
        'with a plain alef' => ['احمد'],
        'with diacritics' => ['أَحمَد'],
        'last name only' => ['ايوبي'],
        'words reversed' => ['الايوبي احمد'],
    ]);

    test('it matches the customer company name', function () {
        $match = Preform::factory()->for(Customer::factory()->wholesale()->create(['name' => 'Joseph Daher', 'company_name' => 'Daher Home Trading']))->create();
        Preform::factory()->create();

        expect(searchedPreformIds($this, 'trading'))->toBe([$match->id]);
    });

    test('it matches the phone in any format', function (string $term) {
        $match = Preform::factory()->for(Customer::factory()->create(['phone' => '03123456']))->create();
        Preform::factory()->for(Customer::factory()->create(['phone' => '71999888']))->create();

        expect(searchedPreformIds($this, $term))->toBe([$match->id]);
    })->with([
        'spaced' => ['03 123 456'],
        'plain' => ['03123456'],
        'international' => ['+961 3 123 456'],
        'partial' => ['123456'],
        'Arabic digits' => ['٠٣١٢٣٤٥٦'],
    ]);

    test('it matches the number with or without a hash, in Arabic digits too', function (string $format) {
        $match = Preform::factory()->create();
        Preform::factory()->create();
        $term = match ($format) {
            'hash' => '#'.$match->number,
            'plain' => (string) $match->number,
            'arabic' => '#'.strtr((string) $match->number, ['0' => '٠', '1' => '١', '2' => '٢', '3' => '٣', '4' => '٤', '5' => '٥', '6' => '٦', '7' => '٧', '8' => '٨', '9' => '٩']),
        };

        expect(searchedPreformIds($this, $term))->toBe([$match->id]);
    })->with(['hash', 'plain', 'arabic']);

    test('it still finds a preform whose customer was archived', function () {
        $customer = Customer::factory()->create(['name' => 'Layla Mansour']);
        $match = Preform::factory()->for($customer)->create();
        $customer->delete();

        expect(searchedPreformIds($this, 'mansour'))->toBe([$match->id]);
    });
});

describe('searching across the status tabs', function () {
    test('a typed search finds pending, archived and cancelled preforms without choosing their tab', function () {
        $customer = Customer::factory()->create(['name' => 'Karim Saade']);
        $active = Preform::factory()->for($customer)->create();
        $pending = Preform::factory()->for($customer)->pending()->create();
        $archived = Preform::factory()->for($customer)->archived()->create();
        $cancelled = Preform::factory()->for($customer)->cancelled()->create();

        expect(searchedPreformIds($this, 'saade'))->toEqualCanonicalizing([$active->id, $pending->id, $archived->id, $cancelled->id]);
    });

    test('the table reports the all tab as the one in effect while searching', function () {
        $user = User::factory()->withRole(RoleName::Sales)->create();

        $this->actingAs($user)->get(route('preforms.index', ['search' => 'x']))
            ->assertInertia(fn (Assert $page) => $page->where('table.filters.status', 'all'));

        $this->actingAs($user)->get(route('preforms.index'))
            ->assertInertia(fn (Assert $page) => $page->where('table.filters.status', 'active'));
    });

    test('a tab chosen while searching still narrows the results', function () {
        $customer = Customer::factory()->create(['name' => 'Karim Saade']);
        Preform::factory()->for($customer)->create();
        $pending = Preform::factory()->for($customer)->pending()->create();

        expect(searchedPreformIds($this, 'saade', ['filter' => ['status' => 'pending']]))->toBe([$pending->id]);
    });

    test('the all tab lists every status without a search', function () {
        Preform::factory()->create();
        Preform::factory()->pending()->create();
        Preform::factory()->archived()->create();

        $this->actingAs(User::factory()->withRole(RoleName::Sales)->create())
            ->get(route('preforms.index', ['filter' => ['status' => 'all']]))
            ->assertInertia(fn (Assert $page) => $page->has('preforms.data', 3));
    });

    test('deleted preforms stay out of a search', function () {
        $customer = Customer::factory()->create(['name' => 'Karim Saade']);
        $gone = Preform::factory()->for($customer)->create();
        $gone->delete();

        expect(searchedPreformIds($this, 'saade'))->toBe([]);
    });
});
