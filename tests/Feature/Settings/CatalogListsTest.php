<?php

use App\Enums\ProductionOrderType;
use App\Enums\RoleName;
use App\Enums\SaleUnit;
use App\Models\FurnitureModel;
use App\Models\FurnitureModelPiece;
use App\Models\LivingRoomSize;
use App\Models\Preform;
use App\Models\ProductCategory;
use App\Models\ProductionOrder;
use App\Models\Supplier;
use App\Models\User;
use App\Support\CatalogLists;
use App\Support\ProductionOrderSheets;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Validator;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
});

function listsAdmin(): User
{
    return User::factory()->withRole(RoleName::Admin)->create();
}

function listsSales(): User
{
    return User::factory()->withRole(RoleName::Sales)->create();
}

/**
 * @param  array<string, mixed>  $attributes
 */
function listsLine(Preform $preform, array $attributes): void
{
    $preform->lines()->create([
        'item_name' => 'Item',
        'quantity' => 1,
        'unit_price' => '100',
        'line_total' => '100',
        ...$attributes,
    ]);
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function listsModelPayload(array $overrides = []): array
{
    return [
        'name' => 'Salerno',
        'category' => 'living_rooms',
        'description' => null,
        'set_retail_price' => '4800',
        'set_wholesale_price' => null,
        'set_cost_price' => null,
        'is_active' => true,
        'pieces' => [],
        ...$overrides,
    ];
}

describe('the seeded lists', function () {
    test('the categories are the old enum values, in order, with their layouts', function () {
        $categories = ProductCategory::query()->orderBy('sort_order')->get();

        expect($categories->pluck('key')->all())->toBe(['living_rooms', 'bedrooms', 'dining_rooms', 'kitchens', 'tables', 'curtains', 'other'])
            ->and($categories->pluck('layout.value', 'key')->all())->toBe([
                'living_rooms' => 'living_room',
                'bedrooms' => 'bedroom',
                'dining_rooms' => 'generic',
                'kitchens' => 'generic',
                'tables' => 'generic',
                'curtains' => 'generic',
                'other' => 'generic',
            ])
            ->and(app(CatalogLists::class)->categoryName('bedrooms'))->toBe('Bedrooms');
    });

    test('the sizes are the old enum values plus corner and chairs', function () {
        $sizes = LivingRoomSize::query()->orderBy('sort_order')->get();

        expect($sizes->pluck('key')->all())->toBe(['large', 'medium', 'small', 'pouf', 'chaise_longue', 'corner', 'chairs'])
            ->and($sizes->firstWhere('key', 'corner')->has_side)->toBeTrue()
            ->and($sizes->firstWhere('key', 'corner')->name_ar)->toBe('زاوية')
            ->and($sizes->firstWhere('key', 'chairs')->has_side)->toBeFalse()
            ->and($sizes->firstWhere('key', 'large')->has_side)->toBeFalse();
    });

    test('names come in the user\'s language, English falling back to the Arabic name', function () {
        $category = ProductCategory::query()->create(['key' => 'rugs', 'name_ar' => 'سجاد', 'name_en' => null, 'layout' => ProductionOrderType::Generic]);

        expect($category->nameIn('en'))->toBe('سجاد')
            ->and($category->nameIn('ar'))->toBe('سجاد')
            ->and(LivingRoomSize::query()->where('key', 'large')->sole()->nameIn('ar'))->toBe('كبير')
            ->and(LivingRoomSize::query()->where('key', 'large')->sole()->nameIn('en'))->toBe('Large');
    });

    test('every page gets the lists as a shared prop', function () {
        $this->actingAs(listsSales())
            ->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('catalog.categories', 7)
                ->has('catalog.sizes', 7)
                ->where('catalog.categories.0.key', 'living_rooms')
                ->where('catalog.categories.0.layout', 'living_room')
                ->where('catalog.sizes.5.has_side', true));
    });
});

describe('managing the categories', function () {
    test('the settings page lists them with usage, for people with settings.manage only', function () {
        FurnitureModel::factory()->create(['category' => 'tables']);

        $this->actingAs(listsAdmin())
            ->get(route('admin.settings.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('categories', 7)
                ->has('sizes', 7)
                ->where('categories.4.key', 'tables')
                ->where('categories.4.in_use', true)
                ->where('categories.5.in_use', false));

        $this->actingAs(listsSales())->get(route('admin.settings.index'))->assertForbidden();
    });

    test('adding one needs the Arabic name and gives a key from the English one', function () {
        $this->actingAs(listsAdmin())
            ->post(route('admin.settings.categories.store'), ['name_ar' => 'وحدات الحائط', 'name_en' => 'Wall units', 'layout' => 'generic'])
            ->assertSessionHasNoErrors();

        $category = ProductCategory::query()->where('key', 'wall_units')->sole();

        expect($category->name_ar)->toBe('وحدات الحائط')
            ->and($category->layout)->toBe(ProductionOrderType::Generic)
            ->and($category->sort_order)->toBe(7);
    });

    test('the English name is optional: English shows the Arabic one and the key is category_N', function () {
        $this->actingAs(listsAdmin())
            ->post(route('admin.settings.categories.store'), ['name_ar' => 'سجاد', 'name_en' => null, 'layout' => 'generic'])
            ->assertSessionHasNoErrors();
        $this->actingAs(listsAdmin())
            ->post(route('admin.settings.categories.store'), ['name_ar' => 'ستائر خارجية', 'name_en' => '', 'layout' => 'generic'])
            ->assertSessionHasNoErrors();

        expect(ProductCategory::query()->where('key', 'category_1')->sole()->nameIn('en'))->toBe('سجاد')
            ->and(ProductCategory::query()->where('key', 'category_2')->exists())->toBeTrue();
    });

    test('the Arabic name is required and a name can\'t be used twice', function () {
        $admin = listsAdmin();

        $this->actingAs($admin)
            ->post(route('admin.settings.categories.store'), ['name_ar' => '', 'name_en' => 'Rugs', 'layout' => 'generic'])
            ->assertSessionHasErrors('name_ar');
        $this->actingAs($admin)
            ->post(route('admin.settings.categories.store'), ['name_ar' => 'جديد', 'name_en' => 'bedrooms', 'layout' => 'generic'])
            ->assertSessionHasErrors('name_en');
        $this->actingAs($admin)
            ->post(route('admin.settings.categories.store'), ['name_ar' => 'غرف النوم', 'name_en' => null, 'layout' => 'generic'])
            ->assertSessionHasErrors('name_ar');
        $this->actingAs($admin)
            ->post(route('admin.settings.categories.store'), ['name_ar' => 'جديد', 'layout' => 'round'])
            ->assertSessionHasErrors('layout');
    });

    test('editing changes the names and the layout, never the key', function () {
        $category = ProductCategory::query()->where('key', 'kitchens')->sole();

        $this->actingAs(listsAdmin())
            ->put(route('admin.settings.categories.update', $category), ['name_ar' => 'مطابخ عصرية', 'name_en' => 'Modern kitchens', 'layout' => 'bedroom'])
            ->assertSessionHasNoErrors();

        expect($category->fresh()->key)->toBe('kitchens')
            ->and($category->fresh()->name_en)->toBe('Modern kitchens')
            ->and($category->fresh()->layout)->toBe(ProductionOrderType::Bedroom)
            ->and(Activity::query()->where('log_name', 'catalog')->where('event', 'updated')->exists())->toBeTrue();
    });

    test('archiving hides it from what is offered and restoring brings it back', function () {
        $admin = listsAdmin();
        $category = ProductCategory::query()->where('key', 'curtains')->sole();

        $this->actingAs($admin)->put(route('admin.settings.categories.archive', $category))->assertSessionHasNoErrors();

        expect($category->fresh()->archived_at)->not->toBeNull()
            ->and(app(CatalogLists::class)->activeCategories()->keys()->all())->not->toContain('curtains');

        $this->actingAs($admin)->put(route('admin.settings.categories.unarchive', $category));

        expect($category->fresh()->archived_at)->toBeNull();
    });

    test('they can be put in a new order, but only with the whole list', function () {
        $admin = listsAdmin();
        $ids = ProductCategory::query()->orderBy('sort_order')->pluck('id')->all();
        $reversed = array_reverse($ids);

        $this->actingAs($admin)->put(route('admin.settings.categories.reorder'), ['ids' => array_slice($reversed, 1)]);

        expect(ProductCategory::query()->orderBy('sort_order')->pluck('id')->all())->toBe($ids);

        $this->actingAs($admin)->put(route('admin.settings.categories.reorder'), ['ids' => $reversed]);

        expect(ProductCategory::query()->orderBy('sort_order')->pluck('id')->all())->toBe($reversed)
            ->and(array_key_first(app(CatalogLists::class)->categories()->all()))->toBe('other');
    });

    test('one in use can\'t be deleted, one nothing uses can', function () {
        $admin = listsAdmin();
        FurnitureModel::factory()->create(['category' => 'tables']);
        Supplier::factory()->supplying(['curtains'])->create();
        $preform = Preform::factory()->create();
        listsLine($preform, ['category' => 'kitchens']);

        foreach (['tables', 'curtains', 'kitchens'] as $key) {
            $this->actingAs($admin)->delete(route('admin.settings.categories.destroy', ProductCategory::query()->where('key', $key)->sole()));

            expect(ProductCategory::query()->where('key', $key)->exists())->toBeTrue();
        }

        $this->actingAs($admin)->delete(route('admin.settings.categories.destroy', ProductCategory::query()->where('key', 'dining_rooms')->sole()))
            ->assertSessionHasNoErrors();

        expect(ProductCategory::query()->where('key', 'dining_rooms')->exists())->toBeFalse()
            ->and(app(CatalogLists::class)->categoryKeys())->not->toContain('dining_rooms');
    });

    test('sales can\'t manage them', function () {
        $sales = listsSales();

        $this->actingAs($sales)->post(route('admin.settings.categories.store'), ['name_ar' => 'جديد', 'layout' => 'generic'])->assertForbidden();
        $this->actingAs($sales)->put(route('admin.settings.categories.archive', ProductCategory::query()->first()))->assertForbidden();
        $this->actingAs($sales)->put(route('admin.settings.sizes.reorder'), ['ids' => []])->assertForbidden();
    });
});

describe('managing the sizes', function () {
    test('adding one: the Arabic name is required, the English one optional (key size_N)', function () {
        $admin = listsAdmin();

        $this->actingAs($admin)
            ->post(route('admin.settings.sizes.store'), ['name_ar' => '', 'has_side' => false])
            ->assertSessionHasErrors('name_ar');
        $this->actingAs($admin)
            ->post(route('admin.settings.sizes.store'), ['name_ar' => 'طاولة جانبية', 'name_en' => null, 'has_side' => false])
            ->assertSessionHasNoErrors();
        $this->actingAs($admin)
            ->post(route('admin.settings.sizes.store'), ['name_ar' => 'ثلاثي', 'name_en' => 'Three seater', 'has_side' => true])
            ->assertSessionHasNoErrors();

        $first = LivingRoomSize::query()->where('key', 'size_1')->sole();

        expect($first->nameIn('en'))->toBe('طاولة جانبية')
            ->and($first->has_side)->toBeFalse()
            ->and(LivingRoomSize::query()->where('key', 'three_seater')->sole()->has_side)->toBeTrue();
    });

    test('they are edited, archived, reordered and deleted like categories', function () {
        $admin = listsAdmin();
        $pouf = LivingRoomSize::query()->where('key', 'pouf')->sole();

        $this->actingAs($admin)->put(route('admin.settings.sizes.update', $pouf), ['name_ar' => 'بوفيه صغير', 'name_en' => 'Small pouf', 'has_side' => true]);
        $this->actingAs($admin)->put(route('admin.settings.sizes.archive', $pouf));

        expect($pouf->fresh()->name_en)->toBe('Small pouf')
            ->and($pouf->fresh()->has_side)->toBeTrue()
            ->and($pouf->fresh()->archived_at)->not->toBeNull()
            ->and(app(CatalogLists::class)->activeSizes()->keys()->all())->not->toContain('pouf');

        $ids = LivingRoomSize::query()->orderBy('sort_order')->pluck('id')->all();
        $this->actingAs($admin)->put(route('admin.settings.sizes.reorder'), ['ids' => array_reverse($ids)]);

        expect(app(CatalogLists::class)->sizes()->keys()->first())->toBe('chairs');
    });

    test('one in use can\'t be deleted, one nothing uses can', function () {
        $admin = listsAdmin();
        $model = FurnitureModel::factory()->livingRoom()->create();

        $this->actingAs($admin)->delete(route('admin.settings.sizes.destroy', LivingRoomSize::query()->where('key', 'large')->sole()));

        expect(LivingRoomSize::query()->where('key', 'large')->exists())->toBeTrue()
            ->and($model->pieces)->not->toBeEmpty();

        $this->actingAs($admin)->delete(route('admin.settings.sizes.destroy', LivingRoomSize::query()->where('key', 'corner')->sole()));

        expect(LivingRoomSize::query()->where('key', 'corner')->exists())->toBeFalse();
    });
});

describe('archived entries on old records', function () {
    test('a new model can\'t take an archived category, an old one keeps it', function () {
        $admin = listsAdmin();
        $model = FurnitureModel::factory()->create(['category' => 'curtains', 'name' => 'Linen']);
        ProductCategory::query()->where('key', 'curtains')->update(['archived_at' => now()]);

        $this->actingAs($admin)
            ->post(route('models.store'), listsModelPayload(['category' => 'curtains']))
            ->assertSessionHasErrors('category');

        $this->actingAs($admin)
            ->put(route('models.update', $model), listsModelPayload(['name' => 'Linen sheer', 'category' => 'curtains']))
            ->assertSessionHasNoErrors();

        expect($model->fresh()->category)->toBe('curtains')
            ->and($model->fresh()->name)->toBe('Linen sheer');
    });

    test('an archived size is refused on a new piece but stays on a model that has it', function () {
        $admin = listsAdmin();
        $model = FurnitureModel::factory()->livingRoom()->create();
        $pouf = $model->pieces->firstWhere('size_type', 'pouf');
        LivingRoomSize::query()->where('key', 'pouf')->update(['archived_at' => now()]);

        $this->actingAs($admin)
            ->post(route('models.store'), listsModelPayload(['pieces' => [['name' => 'Pouf', 'size_type' => 'pouf', 'retail_price' => '100']]]))
            ->assertSessionHasErrors('pieces.0.size_type');

        $this->actingAs($admin)
            ->put(route('models.update', $model), listsModelPayload([
                'name' => $model->name,
                'pieces' => [['id' => $pouf->id, 'name' => 'Pouf', 'size_type' => 'pouf', 'retail_price' => '100']],
            ]))
            ->assertSessionHasNoErrors();

        expect($pouf->fresh()->size_type)->toBe('pouf');
    });

    test('old records still show the name of an archived category', function () {
        $model = FurnitureModel::factory()->create(['category' => 'tables']);
        ProductCategory::query()->where('key', 'tables')->update(['archived_at' => now()]);

        $this->actingAs(listsSales())
            ->get(route('models.show', $model))
            ->assertInertia(fn (Assert $page) => $page
                ->where('model.category', 'tables')
                ->where('catalog.categories.4.key', 'tables')
                ->where('catalog.categories.4.name', 'Tables')
                ->where('catalog.categories.4.archived', true));
    });

    test('the rules offer an archived key only where a record already holds it', function () {
        ProductCategory::query()->where('key', 'kitchens')->update(['archived_at' => now()]);
        $lists = app(CatalogLists::class);
        $passes = fn ($rule): bool => Validator::make(['category' => 'kitchens'], ['category' => [$rule]])->passes();

        expect($lists->categoryName('kitchens'))->toBe('Kitchens')
            ->and($passes($lists->categoryRule([])))->toBeFalse()
            ->and($passes($lists->categoryRule(['kitchens'])))->toBeTrue()
            ->and($passes($lists->categoryRule([null])))->toBeFalse();
    });
});

describe('the category layout decides the production order', function () {
    test('a category added with the bedroom layout makes bedroom orders', function () {
        $category = ProductCategory::query()->create(['key' => 'kids_rooms', 'name_ar' => 'غرف أطفال', 'name_en' => 'Kids rooms', 'layout' => ProductionOrderType::Bedroom, 'sort_order' => 9]);
        $model = FurnitureModel::factory()->withPieces(['Bed', 'Desk'])->create(['category' => $category->key]);
        $preform = Preform::factory()->create();
        listsLine($preform, ['furniture_model_id' => $model->id, 'category' => 'kids_rooms', 'sale_unit' => SaleUnit::Set]);

        $this->actingAs(listsSales())->post(route('production-orders.generate', $preform));

        $order = ProductionOrder::query()->sole();

        expect($order->type)->toBe(ProductionOrderType::Bedroom)
            ->and($order->items->pluck('name')->all())->toBe(['Bed', 'Desk']);
    });

    test('changing the layout later only affects new orders', function () {
        $order = ProductionOrder::factory()->create(['type' => ProductionOrderType::LivingRoom]);
        ProductCategory::query()->where('key', 'living_rooms')->update(['layout' => ProductionOrderType::Generic]);

        expect($order->fresh()->type)->toBe(ProductionOrderType::LivingRoom)
            ->and(app(CatalogLists::class)->layoutFor('living_rooms'))->toBe(ProductionOrderType::Generic);
    });

    test('a model of a living-room layout category takes sizes on its pieces', function () {
        ProductCategory::query()->create(['key' => 'sofas', 'name_ar' => 'كنبات', 'name_en' => 'Sofas', 'layout' => ProductionOrderType::LivingRoom, 'sort_order' => 9]);

        $this->actingAs(listsAdmin())
            ->post(route('models.store'), listsModelPayload(['category' => 'sofas', 'pieces' => [['name' => 'Corner', 'size_type' => 'corner', 'length_cm' => 300, 'depth_cm' => 190, 'retail_price' => '900']]]))
            ->assertSessionHasNoErrors();

        $piece = FurnitureModelPiece::query()->sole();

        expect($piece->size_type)->toBe('corner')
            ->and($piece->length_cm)->toBe(300)
            ->and($piece->depth_cm)->toBe(190);
    });
});

describe('a new size through the whole flow', function () {
    test('it is saved on a model piece and prices like any size', function () {
        $this->actingAs(listsAdmin())
            ->post(route('models.store'), listsModelPayload(['pieces' => [
                ['name' => 'Corner sofa', 'size_type' => 'corner', 'length_cm' => 280, 'depth_cm' => 95, 'retail_price' => '1500', 'wholesale_price' => '1300'],
                ['name' => 'Chairs', 'size_type' => 'chairs', 'retail_price' => '120'],
            ]]))
            ->assertSessionHasNoErrors();

        $pieces = FurnitureModel::query()->sole()->pieces;

        expect($pieces->pluck('size_type')->all())->toBe(['corner', 'chairs'])
            ->and($pieces[0]->retail_price)->toBe('1500.00')
            ->and($pieces[1]->length_cm)->toBeNull();
    });

    test('measurements must be whole centimetres', function () {
        $this->actingAs(listsAdmin())
            ->post(route('models.store'), listsModelPayload(['pieces' => [['name' => 'Sofa', 'size_type' => 'large', 'length_cm' => 0, 'depth_cm' => 5000, 'retail_price' => '10']]]))
            ->assertSessionHasErrors(['pieces.0.length_cm', 'pieces.0.depth_cm']);
    });

    test('generating prefills length and depth from the catalog, for a set and for pieces', function (SaleUnit $unit) {
        $model = FurnitureModel::factory()->create(['category' => 'living_rooms']);
        $corner = FurnitureModelPiece::factory()->for($model)->create(['name' => 'Corner sofa', 'size_type' => 'corner', 'length_cm' => 280, 'depth_cm' => 95, 'sort_order' => 0]);
        FurnitureModelPiece::factory()->for($model)->create(['name' => 'Chairs', 'size_type' => 'chairs', 'length_cm' => 50, 'depth_cm' => null, 'sort_order' => 1]);
        $preform = Preform::factory()->create();
        $line = $preform->lines()->create([
            'furniture_model_id' => $model->id,
            'item_name' => $model->name,
            'category' => 'living_rooms',
            'sale_unit' => $unit,
            'quantity' => 1,
            'unit_price' => '100',
            'line_total' => '100',
        ]);

        if ($unit === SaleUnit::Pieces) {
            $line->pieces()->create(['furniture_model_piece_id' => $corner->id, 'piece_name' => 'Corner sofa', 'size_type' => 'corner', 'quantity' => 2, 'unit_price' => '10', 'line_total' => '20']);
        }

        $this->actingAs(listsSales())->post(route('production-orders.generate', $preform));

        $items = ProductionOrder::query()->sole()->items;
        $row = $items->firstWhere('size_type', 'corner');

        expect($row->quantity)->toBe($unit === SaleUnit::Set ? 1 : 2)
            ->and($row->length_cm)->toBe(280)
            ->and($row->depth_cm)->toBe(95)
            ->and($row->side)->toBeNull()
            ->and($items->pluck('size_type')->all())->toBe($unit === SaleUnit::Set ? ['corner', 'chairs'] : ['corner']);

        if ($unit === SaleUnit::Set) {
            expect($items->firstWhere('size_type', 'chairs')->length_cm)->toBe(50)
                ->and($items->firstWhere('size_type', 'chairs')->depth_cm)->toBeNull();
        }
    })->with([SaleUnit::Set, SaleUnit::Pieces]);

    test('measurements and the side stay editable on the order; a side only sticks to a size that has one', function () {
        $order = ProductionOrder::factory()->create(['type' => ProductionOrderType::LivingRoom]);

        $this->actingAs(listsSales())
            ->put(route('production-orders.update', $order), [
                'model_name' => $order->model_name,
                'items' => [
                    ['size_type' => 'corner', 'quantity' => 1, 'length_cm' => 300, 'depth_cm' => 190, 'side' => 'left'],
                    ['size_type' => 'large', 'quantity' => 2, 'length_cm' => 210, 'depth_cm' => 95, 'side' => 'right'],
                ],
            ])
            ->assertSessionHasNoErrors();

        $items = $order->fresh()->items;

        expect($items->firstWhere('size_type', 'corner')->side?->value)->toBe('left')
            ->and($items->firstWhere('size_type', 'corner')->length_cm)->toBe(300)
            ->and($items->firstWhere('size_type', 'large')->side)->toBeNull()
            ->and($items->firstWhere('size_type', 'large')->depth_cm)->toBe(95);

        $this->actingAs(listsSales())
            ->put(route('production-orders.update', $order), [
                'model_name' => $order->model_name,
                'items' => [['id' => $items->firstWhere('size_type', 'corner')->id, 'size_type' => 'corner', 'quantity' => 1, 'side' => 'diagonal']],
            ])
            ->assertSessionHasErrors('items.0.side');
    });

    test('changing a measurement or the side on a sent order flags it as updated after sending', function () {
        $order = ProductionOrder::factory()->sent()->create(['type' => ProductionOrderType::LivingRoom]);
        $order->items()->create(['size_type' => 'corner', 'quantity' => 1, 'length_cm' => 300, 'depth_cm' => 190, 'side' => 'left']);
        $item = $order->items()->sole();
        $payload = fn (array $changes) => [
            'model_name' => $order->model_name,
            'items' => [['id' => $item->id, 'size_type' => 'corner', 'quantity' => 1, 'length_cm' => 300, 'depth_cm' => 190, 'side' => 'left', ...$changes]],
        ];

        $this->actingAs(listsSales())->put(route('production-orders.update', $order), $payload([]));

        expect($order->fresh()->updated_after_sending_at)->toBeNull();

        $this->actingAs(listsSales())->put(route('production-orders.update', $order), $payload(['side' => 'right']));

        expect($order->fresh()->updated_after_sending_at)->not->toBeNull();

        $order->forceFill(['updated_after_sending_at' => null])->save();
        $this->actingAs(listsSales())->put(route('production-orders.update', $order), $payload(['side' => 'right', 'depth_cm' => 200]));

        expect($order->fresh()->updated_after_sending_at)->not->toBeNull();
    });

    test('the factory sees the measurements and the side', function () {
        $order = ProductionOrder::factory()->sent()->create(['type' => ProductionOrderType::LivingRoom]);
        $order->items()->create(['size_type' => 'corner', 'quantity' => 1, 'length_cm' => 300, 'depth_cm' => 190, 'side' => 'left']);

        $this->actingAs(User::factory()->withRole(RoleName::Factory)->create())
            ->get(route('production-orders.show', $order))
            ->assertInertia(fn (Assert $page) => $page
                ->where('order.items.0.size_type', 'corner')
                ->where('order.items.0.length_cm', 300)
                ->where('order.items.0.depth_cm', 190)
                ->where('order.items.0.side', 'left'));
    });

    test('a corner order prints its size, length by depth and side', function () {
        $order = ProductionOrder::factory()->sent()->create(['type' => ProductionOrderType::LivingRoom]);
        $order->items()->create(['size_type' => 'corner', 'quantity' => 1, 'length_cm' => 280, 'depth_cm' => 95, 'side' => 'left', 'position' => 0]);
        $order->items()->create(['size_type' => 'large', 'quantity' => 2, 'position' => 1]);

        $this->actingAs(User::factory()->withRole(RoleName::Factory)->create())
            ->get(route('print.production-order', [$order, 'lang' => 'en']))
            ->assertOk()
            ->assertSeeInOrder(['Large', '2', 'Corner', '1', '280 × 95', 'cm', 'Left']);

        $this->actingAs(User::factory()->withRole(RoleName::Factory)->create())
            ->get(route('print.production-order', [$order, 'lang' => 'ar']))
            ->assertOk()
            ->assertSee('زاوية')
            ->assertSee('280 × 95', false)
            ->assertSee('يسار');
    });

    test('a bedroom box and a generic row print their measurements too', function () {
        $bedroom = ProductionOrder::factory()->sent()->create(['type' => ProductionOrderType::Bedroom]);
        $bedroom->items()->create(['name' => 'Wardrobe', 'quantity' => 1, 'length_cm' => 220, 'depth_cm' => 60]);
        $generic = ProductionOrder::factory()->sent()->create(['type' => ProductionOrderType::Generic]);
        $generic->items()->create(['name' => 'Console', 'quantity' => 1, 'length_cm' => 120, 'depth_cm' => 40]);
        $user = User::factory()->withRole(RoleName::Factory)->create();

        $this->actingAs($user)->get(route('print.production-order', [$bedroom, 'lang' => 'en']))->assertSee('220 × 60', false);
        $this->actingAs($user)->get(route('print.production-order', [$generic, 'lang' => 'en']))->assertSee('120 × 40', false);
    });

    test('an order using every size still prints, on a page of its own when it does not fit half of one', function () {
        $order = ProductionOrder::factory()->sent()->create(['type' => ProductionOrderType::LivingRoom]);

        foreach (LivingRoomSize::query()->orderBy('sort_order')->get() as $position => $size) {
            $order->items()->create(['size_type' => $size->key, 'quantity' => 1, 'length_cm' => 100, 'depth_cm' => 90, 'side' => $size->has_side ? 'right' : null, 'position' => $position]);
        }

        $order = $order->fresh(['items', 'preform.customer.area', 'media']);
        $sheets = ProductionOrderSheets::for([$order, $order]);

        expect($sheets)->toHaveCount(2);

        $response = $this->actingAs(User::factory()->withRole(RoleName::Factory)->create())
            ->get(route('print.production-order', [$order, 'lang' => 'en']))
            ->assertOk();

        foreach (['Large', 'Medium', 'Small', 'Pouf', 'Chaise longue', 'Corner', 'Chairs'] as $name) {
            $response->assertSee($name);
        }
    });

    test('an empty living-room order lists every size on offer, blank', function () {
        $order = ProductionOrder::factory()->sent()->create(['type' => ProductionOrderType::LivingRoom]);
        LivingRoomSize::query()->where('key', 'pouf')->update(['archived_at' => now()]);

        $this->actingAs(User::factory()->withRole(RoleName::Factory)->create())
            ->get(route('print.production-order', [$order, 'lang' => 'en']))
            ->assertSeeInOrder(['Large', 'Medium', 'Small', 'Chaise longue', 'Corner', 'Chairs'])
            ->assertDontSee('Pouf');
    });

    test('the activity log shows measurements and the side of an order\'s rows', function () {
        $order = ProductionOrder::factory()->sent()->create(['type' => ProductionOrderType::LivingRoom]);

        $this->actingAs(listsSales())->put(route('production-orders.update', $order), [
            'model_name' => $order->model_name,
            'items' => [['size_type' => 'corner', 'quantity' => 1, 'length_cm' => 300, 'depth_cm' => 190, 'side' => 'left']],
        ]);

        $entry = Activity::query()->where('event', 'updated')->where('subject_type', $order->getMorphClass())->latest('id')->first();

        expect($entry->attribute_changes->toArray()['attributes']['items'])->toContain('Corner')->toContain('300 × 190')->toContain('Left');
    });
});
