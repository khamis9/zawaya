<?php

use App\Enums\DisplayStatus;
use App\Enums\RoleName;
use App\Enums\SaleUnit;
use App\Enums\StockStatus;
use App\Models\Customer;
use App\Models\FurnitureModel;
use App\Models\FurnitureModelPiece;
use App\Models\Preform;
use App\Models\ShowroomDisplayItem;
use App\Models\StockItem;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\UploadedFile;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
});

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function displayPayload(FurnitureModel $model, array $overrides = []): array
{
    return [
        'furniture_model_id' => $model->id,
        'sale_unit' => 'set',
        'pieces' => [],
        'color' => 'Sage green',
        'price' => '3900',
        'displayed_on' => '2026-11-01',
        'notes' => null,
        ...$overrides,
    ];
}

function displaySeller(): User
{
    return User::factory()->withRole(RoleName::Sales)->create();
}

/**
 * A display item that was moved to the warehouse, with the stock item made for it.
 *
 * @return array{0: ShowroomDisplayItem, 1: StockItem}
 */
function movedDisplayItem(): array
{
    $item = ShowroomDisplayItem::factory()->create(['color' => 'Walnut']);
    test()->actingAs(displaySeller())->put(route('showroom-display.status', $item), ['status' => 'removed', 'date' => '2026-11-08']);

    $item->refresh();

    return [$item, StockItem::query()->findOrFail($item->stock_item_id)];
}

describe('store', function () {
    test('sales puts a full set on display', function () {
        $seller = User::factory()->withRole(RoleName::Sales)->create();
        $model = FurnitureModel::factory()->create();

        $this->actingAs($seller)
            ->post(route('showroom-display.store'), displayPayload($model))
            ->assertSessionHasNoErrors()
            ->assertInertiaFlash('toast.message', __('showroom_display.toasts.created', ['name' => $model->name]));

        $item = ShowroomDisplayItem::query()->sole();

        expect($item->sale_unit)->toBe(SaleUnit::Set)
            ->and($item->status)->toBe(DisplayStatus::OnDisplay)
            ->and($item->price)->toBe('3900.00')
            ->and($item->displayed_on->toDateString())->toBe('2026-11-01')
            ->and($item->created_by)->toBe($seller->id)
            ->and($item->pieces)->toHaveCount(0);
    });

    test('puts chosen pieces on display with quantities and a name snapshot', function () {
        $model = FurnitureModel::factory()->livingRoom()->create();
        [$large, , $small] = $model->pieces->all();

        $this->actingAs(User::factory()->withRole(RoleName::Sales)->create())
            ->post(route('showroom-display.store'), displayPayload($model, [
                'sale_unit' => 'pieces',
                'pieces' => [
                    ['piece_id' => $large->id, 'quantity' => 1],
                    ['piece_id' => $small->id, 'quantity' => 2],
                ],
            ]))
            ->assertSessionHasNoErrors();

        $pieces = ShowroomDisplayItem::query()->sole()->pieces;

        expect($pieces->map(fn ($piece) => [$piece->piece_name, $piece->quantity])->all())
            ->toBe([[$large->name, 1], [$small->name, 2]]);
    });

    test('rejects pieces of another model and an empty piece list', function () {
        $model = FurnitureModel::factory()->withPieces(['Bed'])->create();
        $foreign = FurnitureModelPiece::factory()->create();
        $seller = User::factory()->withRole(RoleName::Sales)->create();

        $this->actingAs($seller)
            ->post(route('showroom-display.store'), displayPayload($model, [
                'sale_unit' => 'pieces',
                'pieces' => [['piece_id' => $foreign->id, 'quantity' => 1]],
            ]))
            ->assertSessionHasErrors(['pieces.0.piece_id' => __('showroom_display.errors.piece_not_in_model')]);

        $this->actingAs($seller)
            ->post(route('showroom-display.store'), displayPayload($model, ['sale_unit' => 'pieces', 'pieces' => []]))
            ->assertSessionHasErrors('pieces');
    });

    test('requires a model, a price and a display date, and refuses archived models', function () {
        $archived = FurnitureModel::factory()->create();
        $archived->delete();

        $this->actingAs(User::factory()->withRole(RoleName::Sales)->create())
            ->post(route('showroom-display.store'), displayPayload($archived, ['price' => '', 'displayed_on' => '07/11/2026']))
            ->assertSessionHasErrors(['furniture_model_id', 'price', 'displayed_on']);
    });

    test('accounting can view the floor but not change it', function () {
        $accountant = User::factory()->withRole(RoleName::Accounting)->create();
        $item = ShowroomDisplayItem::factory()->create();

        $this->actingAs($accountant)->get(route('showroom-display.index'))->assertOk();
        $this->actingAs($accountant)->post(route('showroom-display.store'), displayPayload($item->furnitureModel))->assertForbidden();
        $this->actingAs($accountant)->put(route('showroom-display.status', $item), ['status' => 'sold', 'date' => '2026-11-07'])->assertForbidden();
    });

    test('the factory cannot see the showroom display', function () {
        $this->actingAs(User::factory()->withRole(RoleName::Factory)->create())
            ->get(route('showroom-display.index'))
            ->assertForbidden();
    });
});

describe('status', function () {
    test('marking an item sold needs the customer who bought it', function () {
        $item = ShowroomDisplayItem::factory()->create();

        $this->actingAs(displaySeller())
            ->put(route('showroom-display.status', $item), ['status' => 'sold', 'date' => '2026-11-05'])
            ->assertSessionHasErrors('customer_id');

        expect($item->fresh()->status)->toBe(DisplayStatus::OnDisplay);
    });

    test('an item is not sold or moved before it was put on display', function (string $status) {
        $item = ShowroomDisplayItem::factory()->create(['displayed_on' => '2026-11-05']);

        $this->actingAs(displaySeller())
            ->put(route('showroom-display.status', $item), ['status' => $status, 'date' => '2026-11-04', 'customer_id' => Customer::factory()->create()->id])
            ->assertSessionHasErrors(['date' => __('showroom_display.errors.before_displayed')]);

        expect($item->fresh()->status)->toBe(DisplayStatus::OnDisplay);
    })->with(['sold', 'removed']);

    test('marks an item sold to a customer on a date and logs it', function () {
        $item = ShowroomDisplayItem::factory()->create();
        $customer = Customer::factory()->create();

        $this->actingAs(displaySeller())
            ->put(route('showroom-display.status', $item), ['status' => 'sold', 'date' => '2026-11-05', 'customer_id' => $customer->id])
            ->assertSessionHasNoErrors();

        $item->refresh();
        $entry = Activity::query()->where('subject_id', $item->id)->where('log_name', 'showroom_display')->where('event', 'updated')->sole();

        expect($item->status)->toBe(DisplayStatus::Sold)
            ->and($item->status_changed_on?->toDateString())->toBe('2026-11-05')
            ->and($item->sold_customer_id)->toBe($customer->id)
            ->and($item->sold_preform_id)->toBeNull()
            ->and($entry->attribute_changes->toArray())->toBe([
                'attributes' => ['status' => 'sold', 'status_changed_on' => '2026-11-05', 'sold_customer_id' => $customer->id],
                'old' => ['status' => 'on_display', 'status_changed_on' => null, 'sold_customer_id' => null],
            ]);
    });

    test('a sale can name one of that customer\'s preforms, and no one else\'s', function () {
        $customer = Customer::factory()->create();
        $own = Preform::factory()->for($customer)->create();
        $foreign = Preform::factory()->create();
        $cancelled = Preform::factory()->for($customer)->cancelled()->create();
        $seller = displaySeller();

        foreach ([$foreign, $cancelled] as $unavailable) {
            $item = ShowroomDisplayItem::factory()->create();

            $this->actingAs($seller)
                ->put(route('showroom-display.status', $item), ['status' => 'sold', 'date' => '2026-11-05', 'customer_id' => $customer->id, 'preform_id' => $unavailable->id])
                ->assertSessionHasErrors('preform_id');
        }

        $item = ShowroomDisplayItem::factory()->create();

        $this->actingAs($seller)
            ->put(route('showroom-display.status', $item), ['status' => 'sold', 'date' => '2026-11-05', 'customer_id' => $customer->id, 'preform_id' => $own->id])
            ->assertSessionHasNoErrors();

        expect($item->fresh()->sold_preform_id)->toBe($own->id);
    });

    test('the sold item shows the customer and sits on the customer\'s page', function () {
        $customer = Customer::factory()->create();
        $item = ShowroomDisplayItem::factory()->sold()->create(['sold_customer_id' => $customer->id]);
        $admin = User::factory()->withRole(RoleName::Admin)->create();

        $this->actingAs($admin)->get(route('showroom-display.show', $item))
            ->assertInertia(fn (Assert $page) => $page->where('item.sold_customer.id', $customer->id)->where('item.sold_customer.name', $customer->name));

        $this->actingAs($admin)->get(route('showroom-display.index', ['filter' => ['status' => 'sold']]))
            ->assertInertia(fn (Assert $page) => $page->where('items.data.0.sold_customer.name', $customer->name));

        $this->actingAs($admin)->get(route('customers.show', $customer))
            ->assertInertia(fn (Assert $page) => $page->loadDeferredProps(fn (Assert $reload) => $reload->has('display_items', 1)->where('display_items.0.id', $item->id)));
    });

    test('a customer with a sold display item can no longer be deleted for good', function () {
        $item = ShowroomDisplayItem::factory()->sold()->create();

        expect($item->soldCustomer->hasLinkedData())->toBeTrue();
    });

    test('moving an item to the warehouse makes a ready-stock item linked both ways', function () {
        $model = FurnitureModel::factory()->livingRoom()->create();
        $model->addMedia(UploadedFile::fake()->image('model.jpg', 800, 600))->toMediaCollection('photo');
        [$large, , $small] = $model->pieces->all();
        $item = ShowroomDisplayItem::factory()->create(['furniture_model_id' => $model->id, 'sale_unit' => SaleUnit::Pieces, 'color' => 'Sage green']);
        $item->pieces()->createMany([
            ['furniture_model_piece_id' => $large->id, 'piece_name' => $large->name, 'quantity' => 1],
            ['furniture_model_piece_id' => $small->id, 'piece_name' => $small->name, 'quantity' => 2],
        ]);
        $this->travelTo('2026-11-10 09:00:00');

        $this->actingAs(displaySeller())
            ->put(route('showroom-display.status', $item), ['status' => 'removed', 'date' => '2026-11-09'])
            ->assertSessionHasNoErrors();

        $item->refresh();
        $stock = StockItem::query()->sole();

        expect($item->status)->toBe(DisplayStatus::Removed)
            ->and($item->status_changed_on?->toDateString())->toBe('2026-11-09')
            ->and($item->stock_item_id)->toBe($stock->id)
            ->and($stock->showroom_display_item_id)->toBe($item->id)
            ->and($stock->status)->toBe(StockStatus::InStock)
            ->and($stock->furniture_model_id)->toBe($model->id)
            ->and($stock->name)->toBe($model->name)
            ->and($stock->quantity)->toBe(1)
            ->and($stock->pieces->map(fn ($piece) => $piece->quantity.' × '.$piece->name)->implode(', '))->toBe("1 × {$large->name}, 2 × {$small->name}")
            ->and($stock->color)->toBe('Sage green')
            ->and($stock->stocked_on->toDateString())->toBe('2026-11-09')
            ->and($stock->notes)->toBe(__('showroom_display.stock_note'))
            ->and($stock->getFirstMedia('images'))->not->toBeNull()
            ->and(Activity::query()->where('subject_type', $item->getMorphClass())->where('subject_id', $item->id)->where('event', 'moved_to_warehouse')->count())->toBe(1)
            ->and(Activity::query()->where('subject_type', $stock->getMorphClass())->where('subject_id', $stock->id)->where('event', 'moved_from_showroom')->count())->toBe(1);
    });

    test('a full set moved to the warehouse lists the model\'s pieces, and its own photo wins over the model\'s', function () {
        $model = FurnitureModel::factory()->withPieces(['Bed', 'Wardrobe'])->create();
        $model->addMedia(UploadedFile::fake()->image('model.jpg', 800, 600))->toMediaCollection('photo');
        $item = ShowroomDisplayItem::factory()->create(['furniture_model_id' => $model->id]);
        $item->addMedia(UploadedFile::fake()->image('floor.jpg', 640, 480))->usingFileName('floor.jpg')->toMediaCollection('photo');
        $this->travelTo('2026-11-10 09:00:00');

        $this->actingAs(displaySeller())->put(route('showroom-display.status', $item), ['status' => 'removed', 'date' => '2026-11-10']);

        $stock = StockItem::query()->sole();

        expect($stock->pieces->pluck('name')->all())->toBe(['Bed', 'Wardrobe'])
            ->and($stock->getFirstMedia('images')?->file_name)->toContain('floor');
    });

    test('moving to the warehouse cannot be dated in the future, and only from the floor', function () {
        $this->travelTo('2026-11-10 09:00:00');
        $item = ShowroomDisplayItem::factory()->create();

        $this->actingAs(displaySeller())->put(route('showroom-display.status', $item), ['status' => 'removed', 'date' => '2026-11-12'])
            ->assertSessionHasErrors('date');
        expect(StockItem::query()->count())->toBe(0);

        $sold = ShowroomDisplayItem::factory()->sold()->create();

        $this->actingAs(displaySeller())->put(route('showroom-display.status', $sold), ['status' => 'removed', 'date' => '2026-11-09'])
            ->assertSessionHasErrors('status');
        expect(StockItem::query()->count())->toBe(0);
    });

    test('putting a sold or legacy removed item back on display starts a new display date', function () {
        $legacy = ShowroomDisplayItem::factory()->removed()->create();
        $sold = ShowroomDisplayItem::factory()->sold()->create();
        $seller = displaySeller();

        foreach ([$legacy, $sold] as $item) {
            $this->actingAs($seller)->put(route('showroom-display.status', $item), ['status' => 'on_display', 'date' => '2026-11-07']);

            $item->refresh();

            expect($item->status)->toBe(DisplayStatus::OnDisplay)
                ->and($item->status_changed_on)->toBeNull()
                ->and($item->sold_customer_id)->toBeNull()
                ->and($item->displayed_on->toDateString())->toBe('2026-11-07');
        }
    });

    test('putting a moved item back on display takes its stock out of the warehouse', function () {
        $this->travelTo('2026-11-10 09:00:00');
        $item = ShowroomDisplayItem::factory()->create();
        $seller = displaySeller();
        $this->actingAs($seller)->put(route('showroom-display.status', $item), ['status' => 'removed', 'date' => '2026-11-08']);
        $stock = StockItem::query()->sole();

        $this->actingAs($seller)->put(route('showroom-display.status', $item), ['status' => 'on_display', 'date' => '2026-11-10'])
            ->assertSessionHasNoErrors();

        $item->refresh();
        $stock->refresh();

        expect($item->status)->toBe(DisplayStatus::OnDisplay)
            ->and($item->displayed_on->toDateString())->toBe('2026-11-10')
            ->and($stock->status)->toBe(StockStatus::Removed)
            ->and($stock->status_changed_on?->toDateString())->toBe('2026-11-10')
            ->and(Activity::query()->where('event', 'returned_to_showroom')->count())->toBe(2);
    });

    test('stock cannot return to the showroom once it was sold', function () {
        $this->travelTo('2026-11-10 09:00:00');
        $item = ShowroomDisplayItem::factory()->create();
        $seller = displaySeller();
        $this->actingAs($seller)->put(route('showroom-display.status', $item), ['status' => 'removed', 'date' => '2026-11-08']);
        $stock = StockItem::query()->sole();
        $this->actingAs($seller)->put(route('warehouse.stock.status', $stock), ['status' => 'sold', 'date' => '2026-11-09']);

        $this->actingAs($seller)->put(route('showroom-display.status', $item), ['status' => 'on_display', 'date' => '2026-11-10'])
            ->assertSessionHasErrors('status');

        expect($item->fresh()->status)->toBe(DisplayStatus::Removed);
    });
});

describe('return to showroom from the warehouse', function () {
    test('puts the display item back on display and marks the stock removed, both logged', function () {
        $this->travelTo('2026-11-10 09:00:00');
        [$item, $stock] = movedDisplayItem();

        $this->actingAs(displaySeller())
            ->put(route('warehouse.stock.return-to-showroom', $stock), ['date' => '2026-11-10', 'note' => 'Customer cancelled'])
            ->assertSessionHasNoErrors();

        $item->refresh();
        $stock->refresh();

        expect($item->status)->toBe(DisplayStatus::OnDisplay)
            ->and($item->displayed_on->toDateString())->toBe('2026-11-10')
            ->and($item->status_changed_on)->toBeNull()
            ->and($stock->status)->toBe(StockStatus::Removed)
            ->and($stock->status_changed_on?->toDateString())->toBe('2026-11-10')
            ->and($stock->status_note)->toBe('Customer cancelled')
            ->and(Activity::query()->where('subject_type', $item->getMorphClass())->where('subject_id', $item->id)->where('event', 'returned_to_showroom')->count())->toBe(1)
            ->and(Activity::query()->where('subject_type', $stock->getMorphClass())->where('subject_id', $stock->id)->where('event', 'returned_to_showroom')->count())->toBe(1);
    });

    test('it needs a stock item that came from the floor, and is in stock', function () {
        $this->travelTo('2026-11-10 09:00:00');
        $seller = displaySeller();

        $free = StockItem::factory()->create();
        $this->actingAs($seller)->put(route('warehouse.stock.return-to-showroom', $free), ['date' => '2026-11-10'])->assertSessionHasErrors('status');

        [, $stock] = movedDisplayItem();
        $this->actingAs($seller)->put(route('warehouse.stock.return-to-showroom', $stock), ['date' => '2026-11-10'])->assertSessionHasNoErrors();
        $this->actingAs($seller)->put(route('warehouse.stock.return-to-showroom', $stock), ['date' => '2026-11-10'])->assertSessionHasErrors('status');
    });

    test('the date cannot be in the future or before the stock came in', function () {
        $this->travelTo('2026-11-10 09:00:00');
        [, $stock] = movedDisplayItem();
        $seller = displaySeller();

        $this->actingAs($seller)->put(route('warehouse.stock.return-to-showroom', $stock), ['date' => '2026-11-12'])->assertSessionHasErrors('date');
        $this->actingAs($seller)->put(route('warehouse.stock.return-to-showroom', $stock), ['date' => '2026-11-01'])->assertSessionHasErrors('date');
        expect($stock->fresh()->status)->toBe(StockStatus::InStock);
    });

    test('it needs permission over both the warehouse and the showroom display', function () {
        $this->travelTo('2026-11-10 09:00:00');
        [, $stock] = movedDisplayItem();

        foreach ([RoleName::Accounting, RoleName::Factory] as $role) {
            $this->actingAs(User::factory()->withRole($role)->create())
                ->put(route('warehouse.stock.return-to-showroom', $stock), ['date' => '2026-11-10'])
                ->assertForbidden();
        }

        expect($stock->fresh()->status)->toBe(StockStatus::InStock);
    });

    test('stock that returned to the floor cannot be put back in stock', function () {
        $this->travelTo('2026-11-10 09:00:00');
        [, $stock] = movedDisplayItem();
        $seller = displaySeller();
        $this->actingAs($seller)->put(route('warehouse.stock.return-to-showroom', $stock), ['date' => '2026-11-10']);

        $this->actingAs($seller)->put(route('warehouse.stock.status', $stock), ['status' => 'in_stock', 'date' => '2026-11-10'])
            ->assertSessionHasErrors('status');
    });
});

describe('index', function () {
    test('shows what is on display by default', function () {
        $onDisplay = ShowroomDisplayItem::factory()->create();
        ShowroomDisplayItem::factory()->sold()->create();
        ShowroomDisplayItem::factory()->removed()->create();

        $this->actingAs(User::factory()->withRole(RoleName::Sales)->create())
            ->get(route('showroom-display.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('showroom-display/index')
                ->has('items.data', 1)
                ->where('items.data.0.id', $onDisplay->id)
                ->where('table.filters.status', 'on_display')
                ->where('table.filter_defaults.status', 'on_display'));
    });

    test('filters by status and by the model category', function () {
        $sofa = FurnitureModel::factory()->create(['category' => 'living_rooms']);
        $bed = FurnitureModel::factory()->create(['category' => 'bedrooms']);
        $soldSofa = ShowroomDisplayItem::factory()->sold()->for($sofa)->create();
        ShowroomDisplayItem::factory()->sold()->for($bed)->create();
        ShowroomDisplayItem::factory()->for($sofa)->create();

        $this->actingAs(User::factory()->withRole(RoleName::Sales)->create())
            ->get(route('showroom-display.index', ['filter' => ['status' => 'sold', 'category' => 'living_rooms']]))
            ->assertInertia(fn (Assert $page) => $page
                ->has('items.data', 1)
                ->where('items.data.0.id', $soldSofa->id));

        $this->actingAs(User::factory()->withRole(RoleName::Sales)->create())
            ->get(route('showroom-display.index', ['filter' => ['status' => 'all']]))
            ->assertInertia(fn (Assert $page) => $page->has('items.data', 3));
    });
});

describe('archive and delete', function () {
    test('sales cannot archive display items', function () {
        $item = ShowroomDisplayItem::factory()->create();

        $this->actingAs(User::factory()->withRole(RoleName::Sales)->create())
            ->delete(route('showroom-display.destroy', $item))
            ->assertForbidden();
    });

    test('an administrator archives and then deletes an item permanently', function () {
        $admin = User::factory()->withRole(RoleName::Admin)->create();
        $item = ShowroomDisplayItem::factory()->create();

        $this->actingAs($admin)->delete(route('showroom-display.destroy', $item));
        $this->actingAs($admin)->delete(route('showroom-display.force-delete', $item));

        expect(ShowroomDisplayItem::withTrashed()->find($item->id))->toBeNull();
    });
});
