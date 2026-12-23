<?php

use App\Enums\CustomerType;
use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Models\FurnitureModel;
use App\Models\FurnitureModelPiece;
use App\Models\ShowroomDisplayItem;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
});

/**
 * A complete, valid model payload.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function modelPayload(array $overrides = []): array
{
    return [
        'name' => 'Milano',
        'category' => 'bedrooms',
        'description' => null,
        'set_retail_price' => '4800',
        'set_wholesale_price' => '4100',
        'set_cost_price' => '2600',
        'is_active' => true,
        'pieces' => [],
        ...$overrides,
    ];
}

describe('store', function () {
    test('an administrator creates a model with pieces in order', function () {
        $admin = User::factory()->withRole(RoleName::Admin)->create();

        $this->actingAs($admin)
            ->post(route('models.store'), modelPayload([
                'category' => 'living_rooms',
                'pieces' => [
                    ['name' => '3-seater sofa', 'size_type' => 'large', 'retail_price' => '1350', 'wholesale_price' => '1150', 'cost_price' => '700'],
                    ['name' => 'Pouf', 'size_type' => 'pouf', 'retail_price' => '220', 'wholesale_price' => null, 'cost_price' => null],
                ],
            ]))
            ->assertSessionHasNoErrors()
            ->assertInertiaFlash('toast.message', __('models.toasts.created', ['name' => 'Milano']));

        $model = FurnitureModel::query()->with('pieces')->sole();

        expect($model->category)->toBe('living_rooms')
            ->and($model->set_retail_price)->toBe('4800.00')
            ->and($model->set_cost_price)->toBe('2600.00')
            ->and($model->created_by)->toBe($admin->id)
            ->and($model->pieces->pluck('name')->all())->toBe(['3-seater sofa', 'Pouf'])
            ->and($model->pieces->first()->cost_price)->toBe('700.00')
            ->and($model->pieces->last()->sort_order)->toBe(1);
    });

    test('a model sold by piece only needs no set price', function () {
        $this->actingAs(User::factory()->withRole(RoleName::Admin)->create())
            ->post(route('models.store'), modelPayload([
                'category' => 'dining_rooms',
                'set_retail_price' => null,
                'set_wholesale_price' => null,
                'set_cost_price' => null,
                'pieces' => [['name' => 'Chair', 'retail_price' => '160']],
            ]))
            ->assertSessionHasNoErrors();

        expect(FurnitureModel::query()->sole()->sellsSet())->toBeFalse();
    });

    test('requires a set price or a piece with a price', function () {
        $this->actingAs(User::factory()->withRole(RoleName::Admin)->create())
            ->post(route('models.store'), modelPayload([
                'set_retail_price' => null,
                'pieces' => [['name' => 'Bed', 'retail_price' => null]],
            ]))
            ->assertSessionHasErrors(['set_retail_price' => __('models.errors.price_required')]);
    });

    test('a living-room piece may have no size, such as chairs', function () {
        $this->actingAs(User::factory()->withRole(RoleName::Admin)->create())
            ->post(route('models.store'), modelPayload([
                'category' => 'living_rooms',
                'pieces' => [
                    ['name' => 'Sofa', 'size_type' => 'large', 'retail_price' => '900'],
                    ['name' => 'Chairs', 'size_type' => null, 'retail_price' => '150'],
                    ['name' => 'Corner table', 'retail_price' => '80'],
                ],
            ]))
            ->assertSessionHasNoErrors();

        expect(FurnitureModel::query()->sole()->pieces->map(fn (FurnitureModelPiece $piece) => [$piece->name, $piece->size_type])->all())
            ->toBe([['Sofa', 'large'], ['Chairs', null], ['Corner table', null]]);
    });

    test('a living-room piece with an unknown size is refused', function () {
        $this->actingAs(User::factory()->withRole(RoleName::Admin)->create())
            ->post(route('models.store'), modelPayload([
                'category' => 'living_rooms',
                'pieces' => [['name' => 'Sofa', 'size_type' => 'huge', 'retail_price' => '900']],
            ]))
            ->assertSessionHasErrors('pieces.0.size_type');
    });

    test('sizes are dropped from pieces of other categories', function () {
        $this->actingAs(User::factory()->withRole(RoleName::Admin)->create())
            ->post(route('models.store'), modelPayload([
                'category' => 'bedrooms',
                'pieces' => [['name' => 'Bed', 'size_type' => 'large', 'retail_price' => '1500']],
            ]));

        expect(FurnitureModelPiece::query()->sole()->size_type)->toBeNull();
    });

    test('requires a name and a category, and rejects prices that are not amounts', function () {
        $this->actingAs(User::factory()->withRole(RoleName::Admin)->create())
            ->post(route('models.store'), modelPayload(['name' => '', 'category' => 'sofas', 'set_retail_price' => '12.345']))
            ->assertSessionHasErrors(['name', 'category', 'set_retail_price']);
    });

    test('sales can view the catalog but not add models', function () {
        $seller = User::factory()->withRole(RoleName::Sales)->create();

        $this->actingAs($seller)->get(route('models.index'))->assertOk();
        $this->actingAs($seller)->post(route('models.store'), modelPayload())->assertForbidden();
    });

    test('the factory opens the catalog but cannot add to it', function () {
        $factory = User::factory()->withRole(RoleName::Factory)->create();

        $this->actingAs($factory)->get(route('models.index'))->assertOk();
        $this->actingAs($factory)->post(route('models.store'), modelPayload())->assertForbidden();
    });
});

describe('update', function () {
    test('updates, adds, reorders and removes pieces in one save', function () {
        $model = FurnitureModel::factory()->withPieces(['Bed', 'Wardrobe', 'Mirror'])->create();
        [$bed, $wardrobe, $mirror] = $model->pieces->all();

        $this->actingAs(User::factory()->withRole(RoleName::Admin)->create())
            ->put(route('models.update', $model), modelPayload([
                'name' => $model->name,
                'pieces' => [
                    ['id' => $wardrobe->id, 'name' => 'Wardrobe', 'retail_price' => '2500'],
                    ['id' => $bed->id, 'name' => 'King bed', 'retail_price' => $bed->retail_price],
                    ['id' => null, 'name' => 'Nightstand', 'retail_price' => '240'],
                ],
            ]))
            ->assertSessionHasNoErrors();

        $pieces = $model->fresh()->pieces;

        expect($pieces->pluck('name')->all())->toBe(['Wardrobe', 'King bed', 'Nightstand'])
            ->and($pieces->first()->retail_price)->toBe('2500.00')
            ->and(FurnitureModelPiece::query()->find($mirror->id))->toBeNull();
    });

    test('rejects a piece that belongs to another model', function () {
        $model = FurnitureModel::factory()->create();
        $other = FurnitureModelPiece::factory()->create();

        $this->actingAs(User::factory()->withRole(RoleName::Admin)->create())
            ->put(route('models.update', $model), modelPayload([
                'pieces' => [['id' => $other->id, 'name' => 'Stolen', 'retail_price' => '10']],
            ]))
            ->assertSessionHasErrors('pieces.0.id');
    });

    test('records price changes, old to new, in one activity entry', function () {
        $model = FurnitureModel::factory()->withPieces(['Bed'])->create(['set_retail_price' => '4800.00']);
        $bed = $model->pieces->sole();

        $this->actingAs(User::factory()->withRole(RoleName::Admin)->create())
            ->put(route('models.update', $model), modelPayload([
                'name' => $model->name,
                'set_retail_price' => '5200',
                'set_wholesale_price' => $model->set_wholesale_price,
                'set_cost_price' => $model->set_cost_price,
                'pieces' => [['id' => $bed->id, 'name' => 'Bed', 'retail_price' => '1905', 'wholesale_price' => $bed->wholesale_price, 'cost_price' => $bed->cost_price]],
            ]));

        $entry = Activity::query()->where('subject_id', $model->id)->where('event', 'updated')->sole();
        $changes = $entry->attribute_changes->toArray();

        expect($changes['old']['set_retail_price'])->toBe('4800.00')
            ->and($changes['attributes']['set_retail_price'])->toBe('5200.00')
            ->and($changes['old']['pieces'][$bed->id]['retail_price'])->toBe($bed->retail_price)
            ->and($changes['attributes']['pieces'][$bed->id]['retail_price'])->toBe('1905.00');
    });

    test('a user without cost access keeps the existing costs when saving', function () {
        Role::findByName(RoleName::Sales->value)->givePermissionTo(PermissionName::ModelsUpdate->value);
        $model = FurnitureModel::factory()->withPieces(['Bed'])->create(['set_cost_price' => '2600.00']);
        $bed = $model->pieces->sole();

        $this->actingAs(User::factory()->withRole(RoleName::Sales)->create())
            ->put(route('models.update', $model), modelPayload([
                'name' => $model->name,
                'set_cost_price' => '1',
                'pieces' => [['id' => $bed->id, 'name' => 'Bed', 'retail_price' => '1500', 'cost_price' => '1']],
            ]))
            ->assertSessionHasNoErrors();

        expect($model->fresh()->set_cost_price)->toBe('2600.00')
            ->and($bed->fresh()->cost_price)->toBe($bed->cost_price);
    });
});

describe('cost prices', function () {
    test('are left out of the list, the page and the picker for roles without cost access', function (RoleName $role) {
        $model = FurnitureModel::factory()->withPieces(['Bed'])->create();
        $user = User::factory()->withRole($role)->create();

        $this->actingAs($user)
            ->get(route('models.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('models.data.0.set_retail_price')
                ->missing('models.data.0.set_cost_price')
                ->missing('models.data.0.pieces.0.cost_price'));

        $this->actingAs($user)
            ->get(route('models.show', $model))
            ->assertInertia(fn (Assert $page) => $page
                ->missing('model.set_cost_price')
                ->missing('model.pieces.0.cost_price'));

        $this->actingAs($user)
            ->getJson(route('models.search'))
            ->assertJsonMissingPath('0.set_cost_price')
            ->assertJsonMissingPath('0.pieces.0.cost_price');
    })->with([
        'sales' => RoleName::Sales,
        'accounting' => RoleName::Accounting,
    ]);

    test('are shown to administrators', function () {
        FurnitureModel::factory()->withPieces(['Bed'])->create(['set_cost_price' => '2600.00']);

        $this->actingAs(User::factory()->withRole(RoleName::Admin)->create())
            ->get(route('models.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('models.data.0.set_cost_price', '2600.00')
                ->has('models.data.0.pieces.0.cost_price'));
    });

    test('changes are hidden from the activity of users without cost access', function () {
        $admin = User::factory()->withRole(RoleName::Admin)->create();
        $model = FurnitureModel::factory()->create(['set_cost_price' => '2600.00']);

        // Only the cost changes.
        $this->actingAs($admin)->put(route('models.update', $model), modelPayload([
            'name' => $model->name,
            'set_retail_price' => $model->set_retail_price,
            'set_wholesale_price' => $model->set_wholesale_price,
            'set_cost_price' => '2700',
        ]));

        $this->actingAs(User::factory()->withRole(RoleName::Sales)->create())
            ->get(route('models.show', $model))
            ->assertInertia(fn (Assert $page) => $page
                ->loadDeferredProps(fn (Assert $reload) => $reload
                    ->has('activity', 1)
                    ->where('activity.0.event', 'created')));

        $this->actingAs($admin)
            ->get(route('models.show', $model))
            ->assertInertia(fn (Assert $page) => $page
                ->loadDeferredProps(fn (Assert $reload) => $reload
                    ->has('activity', 2)
                    ->where('activity.0.changes.0.field', 'set_cost_price')));
    });
});

describe('index', function () {
    test('filters by category and searches by name', function () {
        FurnitureModel::factory()->create(['name' => 'Milano', 'category' => 'bedrooms']);
        FurnitureModel::factory()->create(['name' => 'Milano Dining', 'category' => 'dining_rooms']);
        FurnitureModel::factory()->create(['name' => 'Verona', 'category' => 'bedrooms']);

        $this->actingAs(User::factory()->withRole(RoleName::Sales)->create())
            ->get(route('models.index', ['search' => 'milano', 'filter' => ['category' => 'bedrooms']]))
            ->assertInertia(fn (Assert $page) => $page
                ->component('models/index')
                ->has('models.data', 1)
                ->where('models.data.0.name', 'Milano')
                ->where('table.view', 'grid')
                ->where('table.per_page', 24));
    });

    test('a model sold by piece shows one price: the sum of its pieces, never "from"', function () {
        FurnitureModel::factory()->piecesOnly(['Table', 'Chair'])->create();
        FurnitureModelPiece::query()->where('name', 'Chair')->update(['retail_price' => '99.00', 'wholesale_price' => '80.00']);
        FurnitureModelPiece::query()->where('name', 'Table')->update(['retail_price' => '900.00', 'wholesale_price' => null]);

        $this->actingAs(User::factory()->withRole(RoleName::Sales)->create())
            ->get(route('models.index', ['view' => 'table']))
            ->assertInertia(fn (Assert $page) => $page
                ->where('models.data.0.set_retail_price', null)
                ->where('models.data.0.price', '999.00')
                // A piece without a wholesale price counts at its retail price.
                ->where('models.data.0.wholesale_price', '980.00')
                ->missing('models.data.0.from_price')
                ->where('table.view', 'table'));
    });

    test('a model with a set price shows that price, whatever its pieces cost', function () {
        FurnitureModel::factory()->withPieces(['Bed', 'Wardrobe'])->create(['set_retail_price' => '1500.00', 'set_wholesale_price' => null]);
        FurnitureModelPiece::query()->where('name', 'Bed')->update(['retail_price' => '900.00']);
        FurnitureModelPiece::query()->where('name', 'Wardrobe')->update(['retail_price' => '800.00']);

        $this->actingAs(User::factory()->withRole(RoleName::Sales)->create())
            ->get(route('models.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('models.data.0.price', '1500.00')
                ->where('models.data.0.wholesale_price', '1500.00'));
    });

    test('the price sort uses the same figure', function () {
        FurnitureModel::factory()->piecesOnly(['Table', 'Chair'])->create(['name' => 'By piece']);
        FurnitureModelPiece::query()->update(['retail_price' => '600.00']);
        FurnitureModel::factory()->create(['name' => 'By set', 'set_retail_price' => '1000.00']);

        $this->actingAs(User::factory()->withRole(RoleName::Sales)->create())
            ->get(route('models.index', ['sort' => 'price', 'direction' => 'desc']))
            ->assertInertia(fn (Assert $page) => $page
                ->where('models.data.0.name', 'By piece')
                ->where('models.data.0.price', '1200.00')
                ->where('models.data.1.name', 'By set'));
    });
});

describe('archive and delete', function () {
    test('an administrator archives, restores and deletes an unused model', function () {
        $admin = User::factory()->withRole(RoleName::Admin)->create();
        $model = FurnitureModel::factory()->create();

        $this->actingAs($admin)->delete(route('models.destroy', $model));
        expect($model->fresh()->trashed())->toBeTrue();

        $this->actingAs($admin)->put(route('models.restore', $model));
        expect($model->fresh()->trashed())->toBeFalse();

        $model->delete();
        $this->actingAs($admin)
            ->delete(route('models.force-delete', $model))
            ->assertRedirect(route('models.index', ['filter' => ['status' => 'archived']]));

        expect(FurnitureModel::withTrashed()->find($model->id))->toBeNull();
    });

    test('a model on the showroom floor cannot be deleted permanently', function () {
        $model = FurnitureModel::factory()->create();
        ShowroomDisplayItem::factory()->for($model)->create()->delete();
        $model->delete();

        $this->actingAs(User::factory()->withRole(RoleName::Admin)->create())
            ->delete(route('models.force-delete', $model))
            ->assertInertiaFlash('toast.message', __('models.errors.has_linked_data'));

        expect(FurnitureModel::withTrashed()->find($model->id))->not->toBeNull();
    });
});

describe('prices by customer type', function () {
    test('wholesale customers get the wholesale price, or the retail price when there is none', function () {
        $model = FurnitureModel::factory()->make(['set_retail_price' => '4800.00', 'set_wholesale_price' => null]);
        $piece = FurnitureModelPiece::factory()->make(['retail_price' => '300.00', 'wholesale_price' => '250.00']);

        expect($model->setPriceFor(CustomerType::Retail))->toBe('4800.00')
            ->and($model->setPriceFor(CustomerType::Wholesale))->toBe('4800.00')
            ->and($piece->priceFor(CustomerType::Wholesale))->toBe('250.00')
            ->and($piece->priceFor(CustomerType::Retail))->toBe('300.00');
    });
});
