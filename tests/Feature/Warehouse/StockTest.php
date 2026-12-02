<?php

use App\Actions\Catalog\MoveDisplayItemToWarehouse;
use App\Enums\RoleName;
use App\Enums\StockKind;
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
    $this->travelTo('2026-11-10 09:00:00');
});

function stockUser(RoleName $role = RoleName::Sales): User
{
    return User::factory()->withRole($role)->create();
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function stockPayload(array $overrides = []): array
{
    return [
        'kind' => 'showroom_stock',
        'furniture_model_id' => null,
        'name' => 'Corner sofa',
        'quantity' => 2,
        'pieces' => [
            ['name' => '3-seater', 'size_type' => 'large', 'quantity' => 1, 'length_cm' => 220, 'depth_cm' => 95],
            ['name' => 'Pouf', 'size_type' => 'pouf', 'quantity' => 2],
        ],
        'color' => 'Beige',
        'stocked_on' => '2026-11-05',
        'location' => 'Shelf 3',
        'notes' => 'Wrapped',
        ...$overrides,
    ];
}

describe('adding stock', function () {
    test('sales adds a free-text item', function () {
        $sales = stockUser();

        $this->actingAs($sales)
            ->post(route('warehouse.stock.store'), stockPayload())
            ->assertSessionHasNoErrors()
            ->assertInertiaFlash('toast.message', __('warehouse.stock.toasts.created', ['name' => 'Corner sofa']));

        $item = StockItem::query()->sole();

        expect($item->name)->toBe('Corner sofa')
            ->and($item->quantity)->toBe(2)
            ->and($item->pieces)->toHaveCount(2)
            ->and($item->pieces[0]->name)->toBe('3-seater')
            ->and($item->pieces[0]->size_type)->toBe('large')
            ->and($item->pieces[0]->length_cm)->toBe(220)
            ->and($item->pieces[1]->quantity)->toBe(2)
            ->and($item->kind)->toBe(StockKind::ShowroomStock)
            ->and($item->color)->toBe('Beige')
            ->and($item->stocked_on->toDateString())->toBe('2026-11-05')
            ->and($item->location)->toBe('Shelf 3')
            ->and($item->status)->toBe(StockStatus::InStock)
            ->and($item->furniture_model_id)->toBeNull()
            ->and($item->created_by)->toBe($sales->id);
    });

    test('a catalogue model gives its name when none is typed, and the name survives a rename', function () {
        $model = FurnitureModel::factory()->create(['name' => 'Milano sofa']);

        $this->actingAs(stockUser())
            ->post(route('warehouse.stock.store'), stockPayload(['furniture_model_id' => $model->id, 'name' => null]))
            ->assertSessionHasNoErrors();

        $item = StockItem::query()->sole();
        $model->update(['name' => 'Milano 2']);

        expect($item->refresh()->name)->toBe('Milano sofa')
            ->and($item->furnitureModel->name)->toBe('Milano 2');
    });

    test('needs a name or a model, a quantity of at least 1, and a date that is not in the future', function () {
        $this->actingAs(stockUser())
            ->post(route('warehouse.stock.store'), stockPayload(['name' => null]))
            ->assertSessionHasErrors('name');
        $this->actingAs(stockUser())
            ->post(route('warehouse.stock.store'), stockPayload(['quantity' => 0]))
            ->assertSessionHasErrors('quantity');
        $this->actingAs(stockUser())
            ->post(route('warehouse.stock.store'), stockPayload(['stocked_on' => '2026-11-11']))
            ->assertSessionHasErrors('stocked_on');

        expect(StockItem::query()->count())->toBe(0);
    });

    test('an archived model can not be added', function () {
        $model = FurnitureModel::factory()->create();
        $model->delete();

        $this->actingAs(stockUser())
            ->post(route('warehouse.stock.store'), stockPayload(['furniture_model_id' => $model->id]))
            ->assertSessionHasErrors('furniture_model_id');
    });

    test('takes a photo of its own, and shows the model\'s photo when it has none', function () {
        $model = FurnitureModel::factory()->create();
        $model->addMedia(UploadedFile::fake()->image('model.jpg', 800, 600))->toMediaCollection('photo');

        $this->actingAs(stockUser())
            ->post(route('warehouse.stock.store'), stockPayload(['furniture_model_id' => $model->id, 'images' => [UploadedFile::fake()->image('own.jpg', 800, 600)]]))
            ->assertSessionHasNoErrors();
        $this->actingAs(stockUser())
            ->post(route('warehouse.stock.store'), stockPayload(['furniture_model_id' => $model->id, 'name' => 'Without photo']))
            ->assertSessionHasNoErrors();

        $this->actingAs(stockUser())
            ->get(route('warehouse.stock.index', ['sort' => 'name', 'direction' => 'asc']))
            ->assertInertia(fn (Assert $page) => $page
                ->where('items.data.0.name', 'Corner sofa')
                ->where('items.data.0.image_source', 'item')
                ->where('items.data.1.name', 'Without photo')
                ->where('items.data.1.image_source', 'model')
                ->where('items.data.1.images', []));
    });

    test('needs warehouse.create', function () {
        $this->actingAs(stockUser(RoleName::Accounting))->post(route('warehouse.stock.store'), stockPayload())->assertForbidden();
        $this->actingAs(stockUser(RoleName::Factory))->post(route('warehouse.stock.store'), stockPayload())->assertForbidden();
    });
});

describe('editing stock', function () {
    test('an update is one activity entry with what changed', function () {
        $item = StockItem::factory()->create(['name' => 'Corner sofa', 'quantity' => 2, 'location' => null, 'stocked_on' => '2026-11-05']);

        $this->actingAs(stockUser())
            ->put(route('warehouse.stock.update', $item), stockPayload(['quantity' => 3, 'location' => 'Shelf 3', 'name' => 'Corner sofa']))
            ->assertSessionHasNoErrors();

        $entry = Activity::query()->where('subject_type', $item->getMorphClass())->where('event', 'updated')->sole();

        expect($entry->attribute_changes['attributes']['quantity'])->toBe(3)
            ->and($entry->attribute_changes['old']['quantity'])->toBe(2)
            ->and($entry->attribute_changes['attributes']['location'])->toBe('Shelf 3')
            ->and($item->refresh()->quantity)->toBe(3);
    });

    test('saving without changes writes no entry', function () {
        $item = StockItem::factory()->create(['name' => 'Corner sofa', 'quantity' => 2, 'color' => 'Beige', 'location' => 'Shelf 3', 'notes' => 'Wrapped', 'stocked_on' => '2026-11-05']);
        $sales = stockUser();

        // The first save fills in the pieces; saving the same form again changes nothing.
        $this->actingAs($sales)->put(route('warehouse.stock.update', $item), stockPayload())->assertSessionHasNoErrors();
        Activity::query()->where('event', 'updated')->delete();

        $this->actingAs($sales)->put(route('warehouse.stock.update', $item), stockPayload())->assertSessionHasNoErrors();

        expect(Activity::query()->where('event', 'updated')->count())->toBe(0);
    });

    test('keeps the model link when the form leaves the model alone', function () {
        $model = FurnitureModel::factory()->create();
        $item = StockItem::factory()->create(['furniture_model_id' => $model->id, 'name' => 'Milano']);
        $model->delete();

        $this->actingAs(stockUser())
            ->put(route('warehouse.stock.update', $item), stockPayload(['furniture_model_id' => $model->id, 'name' => 'Milano', 'quantity' => 5]))
            ->assertSessionHasNoErrors();

        expect($item->refresh()->furniture_model_id)->toBe($model->id)->and($item->quantity)->toBe(5);
    });

    test('needs warehouse.update', function () {
        $item = StockItem::factory()->create();

        $this->actingAs(stockUser(RoleName::Accounting))->put(route('warehouse.stock.update', $item), stockPayload())->assertForbidden();
    });
});

describe('statuses', function () {
    test('sells an item to a preform, and logs it with the date and note', function () {
        $item = StockItem::factory()->create(['stocked_on' => '2026-11-01']);
        $preform = Preform::factory()->create();

        $this->actingAs(stockUser())
            ->put(route('warehouse.stock.status', $item), ['status' => 'sold', 'date' => '2026-11-09', 'preform_id' => $preform->id, 'note' => 'Taken today'])
            ->assertSessionHasNoErrors()
            ->assertInertiaFlash('toast.message', __('warehouse.stock.toasts.sold', ['name' => $item->name]));

        $item->refresh();

        expect($item->status)->toBe(StockStatus::Sold)
            ->and($item->status_changed_on->toDateString())->toBe('2026-11-09')
            ->and($item->sold_preform_id)->toBe($preform->id)
            ->and($item->status_note)->toBe('Taken today');

        $entry = Activity::query()->where('event', 'status_changed')->sole();

        expect($entry->attribute_changes['attributes']['status'])->toBe('sold')
            ->and($entry->attribute_changes['attributes']['preform_id'])->toBe($preform->id)
            ->and($entry->attribute_changes['old']['status'])->toBe('in_stock')
            ->and($entry->properties['note'])->toBe('Taken today');
    });

    test('a sale does not need a preform', function () {
        $item = StockItem::factory()->create(['stocked_on' => '2026-11-01']);

        $this->actingAs(stockUser())
            ->put(route('warehouse.stock.status', $item), ['status' => 'sold', 'date' => '2026-11-09'])
            ->assertSessionHasNoErrors();

        expect($item->refresh()->status)->toBe(StockStatus::Sold)->and($item->sold_preform_id)->toBeNull();
    });

    test('a sale can not point at a cancelled or deleted preform', function () {
        $item = StockItem::factory()->create(['stocked_on' => '2026-11-01']);
        $cancelled = Preform::factory()->cancelled()->create();
        $deleted = Preform::factory()->create();
        $deleted->delete();

        $this->actingAs(stockUser())
            ->put(route('warehouse.stock.status', $item), ['status' => 'sold', 'date' => '2026-11-09', 'preform_id' => $cancelled->id])
            ->assertSessionHasErrors('preform_id');
        $this->actingAs(stockUser())
            ->put(route('warehouse.stock.status', $item), ['status' => 'sold', 'date' => '2026-11-09', 'preform_id' => $deleted->id])
            ->assertSessionHasErrors('preform_id');

        expect($item->refresh()->status)->toBe(StockStatus::InStock);
    });

    test('takes an item out of stock, and puts it back (clearing the sale)', function () {
        $item = StockItem::factory()->sold()->create(['stocked_on' => '2026-11-01', 'sold_preform_id' => Preform::factory()->create()->id, 'status_note' => 'x']);

        $this->actingAs(stockUser())
            ->put(route('warehouse.stock.status', $item), ['status' => 'in_stock', 'date' => '2026-11-10'])
            ->assertSessionHasNoErrors();

        $item->refresh();

        expect($item->status)->toBe(StockStatus::InStock)
            ->and($item->status_changed_on)->toBeNull()
            ->and($item->sold_preform_id)->toBeNull()
            ->and($item->status_note)->toBeNull();

        $this->actingAs(stockUser())
            ->put(route('warehouse.stock.status', $item), ['status' => 'removed', 'date' => '2026-11-10', 'note' => 'Damaged'])
            ->assertSessionHasNoErrors();

        expect($item->refresh()->status)->toBe(StockStatus::Removed)->and($item->status_note)->toBe('Damaged');
    });

    test('refuses a change that goes nowhere (already in that state, or sold straight to removed)', function () {
        $inStock = StockItem::factory()->create(['stocked_on' => '2026-11-01']);
        $sold = StockItem::factory()->sold()->create(['stocked_on' => '2026-11-01']);

        $this->actingAs(stockUser())
            ->put(route('warehouse.stock.status', $inStock), ['status' => 'in_stock', 'date' => '2026-11-09'])
            ->assertSessionHasErrors(['status' => __('warehouse.stock.errors.invalid_status_change')]);
        $this->actingAs(stockUser())
            ->put(route('warehouse.stock.status', $sold), ['status' => 'removed', 'date' => '2026-11-09'])
            ->assertSessionHasErrors(['status' => __('warehouse.stock.errors.invalid_status_change')]);
    });

    test('the date can not be in the future or before the goods came in', function () {
        $item = StockItem::factory()->create(['stocked_on' => '2026-11-05']);

        $this->actingAs(stockUser())
            ->put(route('warehouse.stock.status', $item), ['status' => 'sold', 'date' => '2026-11-11'])
            ->assertSessionHasErrors('date');
        $this->actingAs(stockUser())
            ->put(route('warehouse.stock.status', $item), ['status' => 'sold', 'date' => '2026-11-04'])
            ->assertSessionHasErrors('date');

        expect($item->refresh()->status)->toBe(StockStatus::InStock);
    });

    test('needs warehouse.update', function () {
        $item = StockItem::factory()->create();

        $this->actingAs(stockUser(RoleName::Factory))
            ->put(route('warehouse.stock.status', $item), ['status' => 'removed', 'date' => '2026-11-09'])
            ->assertForbidden();
    });
});

describe('the stock list', function () {
    test('shows what is in stock by default; sold and removed are explicit choices', function () {
        $in = StockItem::factory()->create(['name' => 'In stock sofa']);
        StockItem::factory()->sold()->create(['name' => 'Sold sofa']);
        StockItem::factory()->removed()->create(['name' => 'Removed sofa']);

        $this->actingAs(stockUser())
            ->get(route('warehouse.stock.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('warehouse/stock/index')
                ->where('table.filters.status', 'in_stock')
                ->has('items.data', 1)
                ->where('items.data.0.id', $in->id));

        foreach (['sold' => 'Sold sofa', 'removed' => 'Removed sofa'] as $status => $name) {
            $this->actingAs(stockUser())
                ->get(route('warehouse.stock.index', ['filter' => ['status' => $status]]))
                ->assertInertia(fn (Assert $page) => $page->has('items.data', 1)->where('items.data.0.name', $name));
        }

        $this->actingAs(stockUser())
            ->get(route('warehouse.stock.index', ['filter' => ['status' => 'all']]))
            ->assertInertia(fn (Assert $page) => $page->has('items.data', 3));
    });

    test('searches name, colour, place and pieces, and counts the units in stock', function () {
        $sofa = StockItem::factory()->create(['name' => 'Corner sofa', 'quantity' => 2, 'color' => 'Beige', 'location' => 'Shelf 3']);
        $sofa->pieces()->create(['name' => 'pouf', 'quantity' => 1, 'position' => 0]);
        StockItem::factory()->create(['name' => 'Dining table', 'quantity' => 4, 'color' => 'Walnut', 'location' => 'Back corner']);
        $sold = StockItem::factory()->sold()->create(['name' => 'Velvet armchair', 'quantity' => 10, 'color' => 'Grey']);

        foreach (['Corner sofa', 'beige', 'shelf', 'pouf'] as $term) {
            $this->actingAs(stockUser())
                ->get(route('warehouse.stock.index', ['search' => $term]))
                ->assertInertia(fn (Assert $page) => $page->has('items.data', 1)->where('items.data.0.name', 'Corner sofa'));
        }

        // A search isn't hidden by the in-stock default: it finds a sold item too.
        $this->actingAs(stockUser())
            ->get(route('warehouse.stock.index', ['search' => 'velvet']))
            ->assertInertia(fn (Assert $page) => $page->has('items.data', 1)->where('items.data.0.id', $sold->id));

        $this->actingAs(stockUser())
            ->get(route('warehouse.stock.index'))
            ->assertInertia(fn (Assert $page) => $page->where('units_in_stock', 6));
    });

    test('everyone with warehouse.view can look; the factory can not change anything', function () {
        $item = StockItem::factory()->create();

        foreach ([RoleName::Sales, RoleName::Accounting, RoleName::Factory] as $role) {
            $this->actingAs(stockUser($role))->get(route('warehouse.stock.index'))->assertOk();
            $this->actingAs(stockUser($role))->get(route('warehouse.stock.show', $item))->assertOk();
        }

        $this->actingAs(User::factory()->create())->get(route('warehouse.stock.index'))->assertForbidden();
    });

    test('the detail page lists the history', function () {
        $item = StockItem::factory()->create(['stocked_on' => '2026-11-01']);
        $this->actingAs(stockUser())->put(route('warehouse.stock.status', $item), ['status' => 'removed', 'date' => '2026-11-09']);

        $this->actingAs(stockUser())
            ->get(route('warehouse.stock.show', $item))
            ->assertInertia(fn (Assert $page) => $page->component('warehouse/stock/show')->where('item.status', 'removed'));
    });
});

describe('archiving', function () {
    test('Delete archives, hidden from lists, and only warehouse.delete may restore; purging is admin-only', function () {
        $item = StockItem::factory()->create();

        $this->actingAs(stockUser())->delete(route('warehouse.stock.destroy', $item))->assertForbidden();

        $admin = stockUser(RoleName::Admin);
        $this->actingAs($admin)->delete(route('warehouse.stock.destroy', $item))->assertSessionHasNoErrors();

        expect(StockItem::query()->count())->toBe(0);

        $this->actingAs(stockUser())->get(route('warehouse.stock.show', $item))->assertNotFound();
        $this->actingAs($admin)
            ->get(route('warehouse.stock.index', ['filter' => ['status' => 'archived']]))
            ->assertInertia(fn (Assert $page) => $page->has('items.data', 1));

        $this->actingAs(stockUser())->put(route('warehouse.stock.restore', $item))->assertForbidden();
        $this->actingAs($admin)->delete(route('warehouse.stock.force-delete', $item))->assertSessionHasNoErrors();

        expect(StockItem::withTrashed()->count())->toBe(0);

        $second = StockItem::factory()->create();
        $this->actingAs($admin)->delete(route('warehouse.stock.destroy', $second));
        $this->actingAs($admin)->put(route('warehouse.stock.restore', $second))->assertSessionHasNoErrors();

        expect(StockItem::query()->count())->toBe(1);
    });

    test('purging needs the item to be archived first', function () {
        $item = StockItem::factory()->create();

        $this->actingAs(stockUser(RoleName::Admin))
            ->delete(route('warehouse.stock.force-delete', $item))
            ->assertInertiaFlash('toast.message', __('common.archive_first'));

        expect(StockItem::query()->count())->toBe(1);
    });

    test('a model with stock items (even archived) can not be deleted for good', function () {
        $model = FurnitureModel::factory()->create();
        $item = StockItem::factory()->create(['furniture_model_id' => $model->id]);
        $item->delete();

        expect($model->hasLinkedData())->toBeTrue();
    });
});

describe('customer goods', function () {
    test('need a customer; the preform is optional', function () {
        $customer = Customer::factory()->create();

        $this->actingAs(stockUser())
            ->post(route('warehouse.stock.store'), stockPayload(['kind' => 'customer_goods']))
            ->assertSessionHasErrors('customer_id');

        $this->actingAs(stockUser())
            ->post(route('warehouse.stock.store'), stockPayload(['kind' => 'customer_goods', 'customer_id' => $customer->id, 'reason' => 'Unpaid']))
            ->assertSessionHasNoErrors();

        $item = StockItem::query()->sole();

        expect($item->kind)->toBe(StockKind::CustomerGoods)
            ->and($item->customer_id)->toBe($customer->id)
            ->and($item->preform_id)->toBeNull()
            ->and($item->reason)->toBe('Unpaid');
    });

    test('may name one of the customer\'s own preforms, never another customer\'s', function () {
        $customer = Customer::factory()->create();
        $own = Preform::factory()->create(['customer_id' => $customer->id]);
        $foreign = Preform::factory()->create();

        $this->actingAs(stockUser())
            ->post(route('warehouse.stock.store'), stockPayload(['kind' => 'customer_goods', 'customer_id' => $customer->id, 'preform_id' => $foreign->id]))
            ->assertSessionHasErrors('preform_id');

        $this->actingAs(stockUser())
            ->post(route('warehouse.stock.store'), stockPayload(['kind' => 'customer_goods', 'customer_id' => $customer->id, 'preform_id' => $own->id]))
            ->assertSessionHasNoErrors();

        expect(StockItem::query()->sole()->preform_id)->toBe($own->id);
    });

    test('showroom stock keeps no customer, preform or reason', function () {
        $customer = Customer::factory()->create();

        $this->actingAs(stockUser())
            ->post(route('warehouse.stock.store'), stockPayload(['customer_id' => $customer->id, 'reason' => 'Unpaid']))
            ->assertSessionHasNoErrors();

        $item = StockItem::query()->sole();

        expect($item->customer_id)->toBeNull()->and($item->reason)->toBeNull();
    });

    test('a customer with goods can not be deleted for good', function () {
        $item = StockItem::factory()->customerGoods()->create();

        expect($item->customer->hasLinkedData())->toBeTrue();
    });

    test('the list filters by kind and customer', function () {
        $goods = StockItem::factory()->customerGoods()->create(['name' => 'Bed']);
        StockItem::factory()->create(['name' => 'Sofa']);

        $this->actingAs(stockUser())
            ->get(route('warehouse.stock.index', ['filter' => ['kind' => 'customer_goods']]))
            ->assertInertia(fn (Assert $page) => $page->has('items.data', 1)->where('items.data.0.name', 'Bed'));

        $this->actingAs(stockUser())
            ->get(route('warehouse.stock.index', ['filter' => ['customer' => (string) $goods->customer_id]]))
            ->assertInertia(fn (Assert $page) => $page->has('items.data', 1)->where('items.data.0.name', 'Bed')
                ->where('customers.0.id', $goods->customer_id));
    });
});

describe('prices and costs', function () {
    test('sales sees and sets the sale price but never the cost', function () {
        $sales = stockUser();

        $this->actingAs($sales)
            ->post(route('warehouse.stock.store'), stockPayload(['sale_price' => '1200.50', 'cost_price' => '700.00']))
            ->assertSessionHasNoErrors();

        $item = StockItem::query()->sole();

        expect($item->sale_price)->toBe('1200.50')->and($item->cost_price)->toBeNull();

        $this->actingAs($sales)
            ->get(route('warehouse.stock.show', $item))
            ->assertInertia(fn (Assert $page) => $page
                ->where('item.sale_price', '1200.50')
                ->missing('item.cost_price'));

        $this->actingAs($sales)
            ->get(route('warehouse.stock.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('items.data.0.sale_price')
                ->missing('items.data.0.cost_price')
                ->where('totals.sale_value', '2401.00')
                ->missing('totals.cost_value'));
    });

    test('an edit by sales keeps the cost an administrator set', function () {
        $item = StockItem::factory()->create(['cost_price' => '700.00', 'sale_price' => '1000.00', 'stocked_on' => '2026-11-05']);

        $this->actingAs(stockUser())
            ->put(route('warehouse.stock.update', $item), stockPayload(['sale_price' => '1100.00', 'cost_price' => '1.00']))
            ->assertSessionHasNoErrors();

        expect($item->refresh()->cost_price)->toBe('700.00')->and($item->sale_price)->toBe('1100.00');
    });

    test('the admin sees the cost and its total, and the factory sees no prices at all', function () {
        $item = StockItem::factory()->create(['cost_price' => '700.00', 'sale_price' => '1000.00', 'quantity' => 2]);

        $this->actingAs(User::factory()->withRole(RoleName::Admin)->create())
            ->get(route('warehouse.stock.show', $item))
            ->assertInertia(fn (Assert $page) => $page->where('item.cost_price', '700.00'));

        $this->actingAs(User::factory()->withRole(RoleName::Admin)->create())
            ->get(route('warehouse.stock.index'))
            ->assertInertia(fn (Assert $page) => $page->where('totals.cost_value', '1400.00')->where('totals.sale_value', '2000.00')->where('totals.items', 1));

        $this->actingAs(stockUser(RoleName::Factory))
            ->get(route('warehouse.stock.show', $item))
            ->assertInertia(fn (Assert $page) => $page->missingAll(['item.sale_price', 'item.cost_price']));
    });

    test('the activity timeline hides the cost from sales', function () {
        $item = StockItem::factory()->create(['stocked_on' => '2026-11-05']);

        $this->actingAs(User::factory()->withRole(RoleName::Admin)->create())
            ->put(route('warehouse.stock.update', $item), stockPayload(['cost_price' => '700.00']))
            ->assertSessionHasNoErrors();

        $entry = Activity::query()->where('subject_type', $item->getMorphClass())->where('event', 'updated')->sole();

        expect($entry->attribute_changes['attributes'])->toHaveKey('cost_price');

        $this->actingAs(stockUser())
            ->get(route('warehouse.stock.show', $item), ['X-Inertia' => 'true', 'X-Inertia-Partial-Component' => 'warehouse/stock/show', 'X-Inertia-Partial-Data' => 'activity', 'X-Inertia-Version' => inertia()->getVersion()])
            ->assertJsonMissingPath('props.activity.0.changes.cost_price');
    });
});

describe('moving a display item to the warehouse', function () {
    test('makes piece rows from the displayed pieces', function () {
        $model = FurnitureModel::factory()->create(['category' => 'living_rooms']);
        $piece = FurnitureModelPiece::factory()->create(['furniture_model_id' => $model->id, 'name' => 'Armchair', 'size_type' => 'small']);
        $item = ShowroomDisplayItem::factory()->create(['furniture_model_id' => $model->id]);
        $item->pieces()->create(['furniture_model_piece_id' => $piece->id, 'piece_name' => 'Armchair', 'quantity' => 2]);

        MoveDisplayItemToWarehouse::handle($item, '2026-11-09', null);

        $stock = StockItem::query()->sole();

        expect($stock->category)->toBe('living_rooms')
            ->and($stock->pieces)->toHaveCount(1)
            ->and($stock->pieces[0]->name)->toBe('Armchair')
            ->and($stock->pieces[0]->quantity)->toBe(2)
            ->and($stock->pieces[0]->size_type)->toBe('small');
    });
});
