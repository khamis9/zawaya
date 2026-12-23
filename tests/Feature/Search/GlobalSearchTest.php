<?php

use App\Enums\RoleName;
use App\Models\Customer;
use App\Models\FurnitureModel;
use App\Models\MaintenanceRequest;
use App\Models\Preform;
use App\Models\ProductionOrder;
use App\Models\Supplier;
use App\Models\SupplierOrder;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
});

function searcher(RoleName $role): User
{
    return User::factory()->withRole($role)->create();
}

/**
 * The groups the palette would show, keyed by module.
 *
 * @return array<string, array{items: list<array<string, mixed>>, has_more: bool, see_all_url: string}>
 */
function searchGroups(object $test, User $user, string $term): array
{
    $response = $test->actingAs($user)->getJson(route('search', ['q' => $term]))->assertOk();

    return collect($response->json('groups'))->keyBy('key')->all();
}

/**
 * One match in every module, all for the same customer name.
 */
function seedHaddadEverywhere(): array
{
    $customer = Customer::factory()->create(['name' => 'Rami Haddad', 'phone' => '03123456']);
    $preform = Preform::factory()->for($customer)->create(['total' => '1234.56']);

    return [
        'customer' => $customer,
        'preform' => $preform,
        'order' => ProductionOrder::factory()->sent()->create(['preform_id' => $preform->id, 'model_name' => 'Haddad corner sofa']),
        'draft' => ProductionOrder::factory()->create(['preform_id' => $preform->id, 'model_name' => 'Haddad draft']),
        'model' => FurnitureModel::factory()->create(['name' => 'Haddad Royal', 'set_retail_price' => '4321.00', 'set_cost_price' => '2468.00']),
        'supplier' => Supplier::factory()->create(['name' => 'Haddad Wood Supplies', 'contact_person' => 'Samir']),
        'maintenance' => MaintenanceRequest::factory()->create(['customer_id' => $customer->id, 'details' => 'Loose leg']),
    ];
}

describe('access', function () {
    test('guests are turned away', function () {
        $this->getJson(route('search', ['q' => 'haddad']))->assertUnauthorized();
    });

    test('a term under two characters returns nothing', function () {
        seedHaddadEverywhere();

        expect(searchGroups($this, searcher(RoleName::Admin), 'h'))->toBe([])
            ->and(searchGroups($this, searcher(RoleName::Admin), ' '))->toBe([]);
    });

    test('a user without any module permission gets nothing', function () {
        seedHaddadEverywhere();

        expect(searchGroups($this, User::factory()->create(), 'haddad'))->toBe([]);
    });

    test('each role only gets the modules it may view', function (RoleName $role, array $modules) {
        seedHaddadEverywhere();

        expect(array_keys(searchGroups($this, searcher($role), 'haddad')))->toEqualCanonicalizing($modules);
    })->with([
        'admin' => [RoleName::Admin, ['preforms', 'customers', 'models', 'suppliers', 'production_orders', 'maintenance']],
        'sales' => [RoleName::Sales, ['preforms', 'customers', 'models', 'production_orders', 'maintenance']],
        'accounting' => [RoleName::Accounting, ['preforms', 'customers', 'models', 'suppliers']],
        'factory' => [RoleName::Factory, ['models', 'production_orders']],
    ]);
});

describe('results', function () {
    test('they are grouped by module with the fields a row needs', function () {
        $records = seedHaddadEverywhere();
        $groups = searchGroups($this, searcher(RoleName::Admin), 'haddad');

        expect($groups['preforms']['items'])->toHaveCount(1)
            ->and($groups['preforms']['items'][0])->toMatchArray([
                'id' => $records['preform']->id,
                'title' => '#'.$records['preform']->number,
                'subtitle' => 'Rami Haddad',
                'status' => 'active',
                'url' => route('preforms.show', $records['preform'], false),
            ])
            ->and($groups['customers']['items'][0])->toMatchArray(['title' => 'Rami Haddad', 'phone' => '03 123 456', 'url' => route('customers.show', $records['customer'], false)])
            ->and($groups['models']['items'][0])->toMatchArray(['title' => 'Haddad Royal', 'category' => 'bedrooms', 'photo' => null])
            ->and($groups['suppliers']['items'][0])->toMatchArray(['title' => 'Haddad Wood Supplies', 'subtitle' => 'Samir'])
            ->and($groups['maintenance']['items'][0])->toMatchArray(['title' => 'Rami Haddad', 'subtitle' => 'Loose leg', 'status' => 'open']);
    });

    test('a module with no match is left out', function () {
        Customer::factory()->create(['name' => 'Rami Haddad']);

        expect(array_keys(searchGroups($this, searcher(RoleName::Admin), 'haddad')))->toBe(['customers']);
    });

    test('a group is capped at five rows and says when there is more', function () {
        foreach (range(1, 7) as $n) {
            Customer::factory()->create(['name' => "Haddad number $n"]);
        }
        $groups = searchGroups($this, searcher(RoleName::Sales), 'haddad');

        expect($groups['customers']['items'])->toHaveCount(5)
            ->and($groups['customers']['has_more'])->toBeTrue();

        Customer::query()->where('name', 'like', '%number 6')->orWhere('name', 'like', '%number 7')->delete();
        $groups = searchGroups($this, searcher(RoleName::Sales), 'haddad');

        expect($groups['customers']['items'])->toHaveCount(5)
            ->and($groups['customers']['has_more'])->toBeFalse();
    });

    test('see all links carry the search, and ask for every status where a list defaults to one', function () {
        seedHaddadEverywhere();
        $groups = searchGroups($this, searcher(RoleName::Admin), 'haddad');

        expect($groups['preforms']['see_all_url'])->toBe(route('preforms.index', ['search' => 'haddad', 'filter' => ['status' => 'all']], false))
            ->and($groups['maintenance']['see_all_url'])->toBe(route('maintenance.index', ['search' => 'haddad', 'filter' => ['status' => 'all']], false))
            ->and($groups['customers']['see_all_url'])->toBe(route('customers.index', ['search' => 'haddad'], false))
            ->and($groups['models']['see_all_url'])->toBe(route('models.index', ['search' => 'haddad'], false))
            ->and($groups['suppliers']['see_all_url'])->toBe(route('suppliers.index', ['search' => 'haddad'], false))
            ->and($groups['production_orders']['see_all_url'])->toBe(route('production-orders.index', ['search' => 'haddad'], false));
    });

    test('archived and deleted records are not offered', function () {
        $customer = Customer::factory()->create(['name' => 'Rami Haddad']);
        $preform = Preform::factory()->for($customer)->create();
        $preform->delete();
        FurnitureModel::factory()->create(['name' => 'Haddad Gone'])->delete();
        Supplier::factory()->create(['name' => 'Haddad Gone'])->delete();
        MaintenanceRequest::factory()->create(['customer_id' => $customer->id])->delete();
        $groups = searchGroups($this, searcher(RoleName::Admin), 'haddad');

        expect(array_keys($groups))->toBe(['customers']);

        $customer->delete();

        expect(searchGroups($this, searcher(RoleName::Admin), 'haddad'))->toBe([]);
    });

    test('pending, archived and cancelled preforms are found with their status', function () {
        $customer = Customer::factory()->create(['name' => 'Rami Haddad']);
        Preform::factory()->for($customer)->pending()->create();
        Preform::factory()->for($customer)->archived()->create();
        Preform::factory()->for($customer)->cancelled()->create();
        $statuses = collect(searchGroups($this, searcher(RoleName::Sales), 'haddad')['preforms']['items'])->pluck('status')->all();

        expect($statuses)->toEqualCanonicalizing(['pending', 'archived', 'cancelled']);
    });
});

describe('matching', function () {
    test('Arabic names match whatever the letter variant, diacritics or word order', function (string $term) {
        $customer = Customer::factory()->create(['name' => 'أحمد الأيوبي']);
        $preform = Preform::factory()->for($customer)->create();
        Customer::factory()->create(['name' => 'نادية خوري']);
        $groups = searchGroups($this, searcher(RoleName::Sales), $term);

        expect(collect($groups['customers']['items'])->pluck('id')->all())->toBe([$customer->id])
            ->and(collect($groups['preforms']['items'])->pluck('id')->all())->toBe([$preform->id]);
    })->with(['أحمد', 'احمد', 'أَحمَد', 'الايوبي', 'الأيوبي أحمد']);

    test('English names match partially and in any word order', function (string $term) {
        $customer = Customer::factory()->create(['name' => 'Rami Haddad']);
        Customer::factory()->create(['name' => 'Nadia Khoury']);

        expect(collect(searchGroups($this, searcher(RoleName::Sales), $term)['customers']['items'])->pluck('id')->all())->toBe([$customer->id]);
    })->with(['hadd', 'RAMI', 'haddad rami']);

    test('phones match in any format, with Arabic digits too', function (string $term) {
        $customer = Customer::factory()->create(['name' => 'Rami Haddad', 'phone' => '03123456']);
        $supplier = Supplier::factory()->create(['phone' => '03123456']);
        Customer::factory()->create(['phone' => '71999888']);
        $groups = searchGroups($this, searcher(RoleName::Admin), $term);

        expect(collect($groups['customers']['items'])->pluck('id')->all())->toBe([$customer->id])
            ->and(collect($groups['suppliers']['items'])->pluck('id')->all())->toBe([$supplier->id]);
    })->with(['03 123 456', '03123456', '+961 3 123 456', '123456', '٠٣١٢٣٤٥٦']);

    test('preform numbers match with a hash, without one and in Arabic digits', function (string $format) {
        // Numbers of two digits or more, so every format clears the minimum length.
        Preform::factory()->count(10)->create();
        $preform = Preform::factory()->create();
        Preform::factory()->create();
        $term = match ($format) {
            'hash' => '#'.$preform->number,
            'plain' => (string) $preform->number,
            'arabic' => '#'.strtr((string) $preform->number, ['0' => '٠', '1' => '١', '2' => '٢', '3' => '٣', '4' => '٤', '5' => '٥', '6' => '٦', '7' => '٧', '8' => '٨', '9' => '٩']),
        };

        expect(collect(searchGroups($this, searcher(RoleName::Sales), $term)['preforms']['items'] ?? [])->pluck('id')->all())
            ->toBe([$preform->id]);
    })->with(['hash', 'plain', 'arabic']);

    test('production orders are found by preform number and by customer name', function () {
        $records = seedHaddadEverywhere();
        $byName = searchGroups($this, searcher(RoleName::Sales), 'haddad')['production_orders']['items'];
        $byNumber = searchGroups($this, searcher(RoleName::Sales), '#'.$records['preform']->number)['production_orders']['items'];

        expect(collect($byName)->pluck('id')->all())->toEqualCanonicalizing([$records['order']->id, $records['draft']->id])
            ->and(collect($byNumber)->pluck('id')->all())->toEqualCanonicalizing([$records['order']->id, $records['draft']->id]);
    });

    test('maintenance is found by the customer name or phone, not by its details', function () {
        $customer = Customer::factory()->create(['name' => 'Rami Haddad', 'phone' => '03123456']);
        $request = MaintenanceRequest::factory()->create(['customer_id' => $customer->id, 'details' => 'Drawer rail']);
        $user = searcher(RoleName::Sales);

        expect(collect(searchGroups($this, $user, 'haddad')['maintenance']['items'])->pluck('id')->all())->toBe([$request->id])
            ->and(collect(searchGroups($this, $user, '03123456')['maintenance']['items'])->pluck('id')->all())->toBe([$request->id])
            ->and(searchGroups($this, $user, 'drawer'))->toBe([]);
    });
});

describe('what stays private', function () {
    test('costs never reach the results, whoever searches', function (RoleName $role) {
        seedHaddadEverywhere();
        $body = $this->actingAs(searcher($role))->getJson(route('search', ['q' => 'haddad']))->assertOk()->getContent();

        foreach (['2468', 'cost'] as $leak) {
            expect($body)->not->toContain($leak);
        }
    })->with([RoleName::Admin, RoleName::Sales, RoleName::Accounting, RoleName::Factory]);

    test('money shows only where the viewer may see it', function (RoleName $role, array $expected) {
        $records = seedHaddadEverywhere();
        SupplierOrder::factory()->for($records['supplier'])->create(['total' => '777.00']);
        $groups = searchGroups($this, searcher($role), 'haddad');

        $money = fn (string $group): array => collect($groups[$group]['items'][0] ?? [])->only(['price', 'total', 'remaining', 'balance'])->all();

        foreach (['preforms', 'customers', 'models', 'suppliers'] as $group) {
            if (! isset($groups[$group])) {
                continue;
            }

            expect($money($group))->toBe($expected[$group] ?? []);
        }
    })->with([
        'admin sees every figure' => [RoleName::Admin, [
            'preforms' => ['total' => '1234.56', 'remaining' => '1234.56'],
            'customers' => ['balance' => '1234.56'],
            'models' => ['price' => '4321.00'],
            'suppliers' => ['balance' => '777.00'],
        ]],
        'sales sees preform and model figures, no balances' => [RoleName::Sales, [
            'preforms' => ['total' => '1234.56', 'remaining' => '1234.56'],
            'models' => ['price' => '4321.00'],
        ]],
        'accounting sees preform, customer balance, model and supplier balance' => [RoleName::Accounting, [
            'preforms' => ['total' => '1234.56', 'remaining' => '1234.56'],
            'customers' => ['balance' => '1234.56'],
            'models' => ['price' => '4321.00'],
            'suppliers' => ['balance' => '777.00'],
        ]],
        'the factory sees none' => [RoleName::Factory, []],
    ]);

    test('a user with preforms.view but the factory role gets no preform money', function () {
        $records = seedHaddadEverywhere();
        $user = searcher(RoleName::Factory);
        $user->givePermissionTo('preforms.view');

        $body = $this->actingAs($user)->getJson(route('search', ['q' => 'haddad']))->assertOk()->getContent();

        expect($body)->not->toContain('1234.56')->not->toContain('"total"')->not->toContain('"remaining"')->not->toContain('"balance"');
    });

    test('a customer balance counts what was paid and leaves out cancelled preforms', function () {
        $records = seedHaddadEverywhere();
        Preform::factory()->for($records['customer'])->cancelled()->create(['total' => '500.00']);

        $groups = searchGroups($this, searcher(RoleName::Admin), 'haddad');

        expect($groups['customers']['items'][0]['balance'])->toBe('1234.56');
    });

    test('the factory only finds orders that were sent, with no phone or preform link', function () {
        $records = seedHaddadEverywhere();
        $groups = searchGroups($this, searcher(RoleName::Factory), 'haddad');

        // The catalog is open to it, without a price.
        expect(array_keys($groups))->toEqualCanonicalizing(['models', 'production_orders'])
            ->and($groups['production_orders']['items'])->toHaveCount(1)
            ->and($groups['models']['items'][0])->not->toHaveKey('price');

        $item = $groups['production_orders']['items'][0];

        expect($item['id'])->toBe($records['order']->id)
            ->and(array_keys($item))->toEqualCanonicalizing(['id', 'title', 'subtitle', 'number', 'status', 'url'])
            ->and($item['url'])->toBe(route('production-orders.show', $records['order'], false))
            ->and(json_encode($groups))->not->toContain('preforms/')
            ->not->toContain('03 123 456')
            ->not->toContain('03123456');
    });

    test('the factory cannot find an order by the customer phone', function () {
        seedHaddadEverywhere();

        expect(searchGroups($this, searcher(RoleName::Factory), '03123456'))->toBe([]);
    });

    test('the factory finds a sent order by preform number and by name in any word order', function () {
        $records = seedHaddadEverywhere();
        $factory = searcher(RoleName::Factory);

        expect(collect(searchGroups($this, $factory, '#'.$records['preform']->number)['production_orders']['items'])->pluck('id')->all())->toBe([$records['order']->id])
            ->and(collect(searchGroups($this, $factory, 'haddad rami')['production_orders']['items'])->pluck('id')->all())->toBe([$records['order']->id]);
    });
});
