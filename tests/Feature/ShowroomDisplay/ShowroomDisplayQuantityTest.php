<?php

use App\Enums\DisplayStatus;
use App\Enums\RoleName;
use App\Enums\SaleUnit;
use App\Enums\StockStatus;
use App\Models\Customer;
use App\Models\FurnitureModel;
use App\Models\ShowroomDisplayItem;
use App\Models\StockItem;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seller = User::factory()->withRole(RoleName::Sales)->create();
    $this->admin = User::factory()->withRole(RoleName::Admin)->create();
});

function displayWithPieces(int $quantity): ShowroomDisplayItem
{
    $model = FurnitureModel::factory()->withPieces(['Sofa', 'Pouf'])->create();
    $item = ShowroomDisplayItem::factory()->create([
        'furniture_model_id' => $model->id,
        'sale_unit' => SaleUnit::Pieces,
        'quantity' => $quantity,
    ]);

    foreach ($model->pieces as $piece) {
        $item->pieces()->create(['furniture_model_piece_id' => $piece->id, 'furniture_model_id' => $model->id, 'piece_name' => $piece->name, 'quantity' => 1]);
    }

    return $item;
}

function stockOf(int $quantity): StockItem
{
    $stock = StockItem::factory()->create(['quantity' => $quantity, 'sale_price' => '500.00']);
    $stock->pieces()->create(['name' => 'Sofa', 'quantity' => 1, 'position' => 0]);

    return $stock;
}

describe('selling part of a display item', function () {
    test('2 of 5 leaves 3 on display and one sold record of 2', function () {
        $item = displayWithPieces(5);
        $customer = Customer::factory()->create();

        $this->actingAs($this->seller)
            ->put(route('showroom-display.status', $item), ['status' => 'sold', 'date' => today()->toDateString(), 'customer_id' => $customer->id, 'sale_channel' => 'wholesale', 'quantity' => 2])
            ->assertSessionHasNoErrors();

        $sold = ShowroomDisplayItem::query()->where('status', DisplayStatus::Sold)->sole();

        expect($item->refresh()->quantity)->toBe(3)
            ->and($item->status)->toBe(DisplayStatus::OnDisplay)
            ->and($sold->id)->not->toBe($item->id)
            ->and($sold->quantity)->toBe(2)
            ->and($sold->sold_customer_id)->toBe($customer->id)
            ->and($sold->sale_channel)->toBe('wholesale')
            ->and($sold->furniture_model_id)->toBe($item->furniture_model_id)
            ->and($sold->stock_item_id)->toBeNull()
            ->and($sold->pieces->pluck('piece_name')->all())->toBe($item->pieces->pluck('piece_name')->all());
    });

    test('no quantity sells everything, and more than available is refused', function () {
        $item = displayWithPieces(5);
        $customer = Customer::factory()->create();
        $payload = ['status' => 'sold', 'date' => today()->toDateString(), 'customer_id' => $customer->id, 'sale_channel' => 'retail'];

        $this->actingAs($this->seller)->put(route('showroom-display.status', $item), [...$payload, 'quantity' => 6])
            ->assertSessionHasErrors('quantity');

        expect($item->refresh()->status)->toBe(DisplayStatus::OnDisplay)->and($item->quantity)->toBe(5);

        $this->actingAs($this->seller)->put(route('showroom-display.status', $item), $payload)->assertSessionHasNoErrors();

        expect(ShowroomDisplayItem::query()->count())->toBe(1)
            ->and($item->refresh()->status)->toBe(DisplayStatus::Sold)
            ->and($item->quantity)->toBe(5);
    });
});

describe('selling part of the stock', function () {
    test('2 of 5 leaves 3 in stock and one sold record of 2', function () {
        $stock = stockOf(5);

        $this->actingAs($this->seller)
            ->put(route('warehouse.stock.status', $stock), ['status' => 'sold', 'date' => today()->toDateString(), 'quantity' => 2])
            ->assertSessionHasNoErrors();

        $sold = StockItem::query()->where('status', StockStatus::Sold)->sole();

        expect($stock->refresh()->quantity)->toBe(3)
            ->and($stock->status)->toBe(StockStatus::InStock)
            ->and($sold->quantity)->toBe(2)
            ->and($sold->showroom_display_item_id)->toBeNull()
            ->and($sold->pieces->pluck('name')->all())->toBe(['Sofa']);
    });

    test('no quantity takes everything, and more than available is refused', function () {
        $stock = stockOf(5);

        $this->actingAs($this->seller)->put(route('warehouse.stock.status', $stock), ['status' => 'removed', 'date' => today()->toDateString(), 'quantity' => 9])
            ->assertSessionHasErrors('quantity');

        expect($stock->refresh()->status)->toBe(StockStatus::InStock);

        $this->actingAs($this->seller)->put(route('warehouse.stock.status', $stock), ['status' => 'removed', 'date' => today()->toDateString()])
            ->assertSessionHasNoErrors();

        expect(StockItem::query()->count())->toBe(1)->and($stock->refresh()->status)->toBe(StockStatus::Removed)->and($stock->quantity)->toBe(5);
    });
});

describe('moving between the warehouse and the floor', function () {
    test('a display item moves to the warehouse with its quantity, and comes back with the stock quantity', function () {
        $item = displayWithPieces(4);

        $this->actingAs($this->admin)->put(route('showroom-display.status', $item), ['status' => 'removed', 'date' => today()->toDateString()])
            ->assertSessionHasNoErrors();

        $stock = StockItem::query()->sole();
        expect($stock->quantity)->toBe(4);

        $stock->update(['quantity' => 3]);

        $this->actingAs($this->admin)->put(route('warehouse.stock.return-to-showroom', $stock), ['date' => today()->toDateString()])
            ->assertSessionHasNoErrors();

        expect($item->refresh()->status)->toBe(DisplayStatus::OnDisplay)->and($item->quantity)->toBe(3);
    });
});

describe('put in showroom', function () {
    test('1 of 3 leaves 2 in stock and makes a display item with the pieces\' own models', function () {
        $model = FurnitureModel::factory()->create();
        $other = FurnitureModel::factory()->withPieces(['Bed'])->create();
        $stock = StockItem::factory()->create(['furniture_model_id' => $model->id, 'quantity' => 3, 'sale_price' => '700.00', 'color' => 'Sage']);
        $stock->pieces()->create(['furniture_model_piece_id' => $other->pieces->first()->id, 'name' => 'Bed', 'quantity' => 2, 'position' => 0]);

        $response = $this->actingAs($this->seller)
            ->put(route('warehouse.stock.put-in-showroom', $stock), ['date' => today()->toDateString(), 'price' => '650', 'quantity' => 1]);

        $item = ShowroomDisplayItem::query()->sole();
        $response->assertRedirect(route('showroom-display.show', $item));

        expect($stock->refresh()->quantity)->toBe(2)
            ->and($stock->status)->toBe(StockStatus::InStock)
            ->and($item->quantity)->toBe(1)
            ->and($item->price)->toBe('650.00')
            ->and($item->color)->toBe('Sage')
            ->and($item->furniture_model_id)->toBe($model->id)
            ->and($item->stock_item_id)->toBeNull()
            ->and($item->pieces->sole()->furniture_model_id)->toBe($other->id)
            ->and($item->pieces->sole()->quantity)->toBe(2);
    });

    test('the last one marks the stock removed', function () {
        $stock = stockOf(1);

        $this->actingAs($this->seller)->put(route('warehouse.stock.put-in-showroom', $stock), ['date' => today()->toDateString(), 'price' => '500'])
            ->assertSessionHasNoErrors();

        expect($stock->refresh()->status)->toBe(StockStatus::Removed)
            ->and($stock->status_note)->toBe(__('warehouse.stock.moved_to_showroom_note'))
            ->and(ShowroomDisplayItem::query()->count())->toBe(1);
    });

    test('more than the stock holds is refused', function () {
        $stock = stockOf(2);

        $this->actingAs($this->seller)->put(route('warehouse.stock.put-in-showroom', $stock), ['date' => today()->toDateString(), 'price' => '500', 'quantity' => 3])
            ->assertSessionHasErrors('quantity');

        expect($stock->refresh()->quantity)->toBe(2)->and(ShowroomDisplayItem::query()->count())->toBe(0);
    });

    test('an item with no model goes to the showroom and back with its pieces', function () {
        $stock = StockItem::factory()->create(['furniture_model_id' => null, 'name' => 'Oak table', 'quantity' => 1, 'sale_price' => '300.00']);
        $stock->pieces()->create(['name' => 'Top', 'quantity' => 1, 'position' => 0]);
        $stock->pieces()->create(['name' => 'Legs', 'quantity' => 4, 'position' => 1]);

        $this->actingAs($this->admin)->put(route('warehouse.stock.put-in-showroom', $stock), ['date' => today()->toDateString(), 'price' => '300'])
            ->assertSessionHasNoErrors();

        $item = ShowroomDisplayItem::query()->sole();
        expect($item->furniture_model_id)->toBeNull()
            ->and($item->item_name)->toBe('Oak table')
            ->and($item->displayName())->toBe('Oak table')
            ->and($item->pieces->pluck('piece_name')->all())->toBe(['Top', 'Legs']);

        // Edited by its own name: the pieces stay.
        $this->actingAs($this->admin)->put(route('showroom-display.update', $item), [
            'item_name' => 'Oak dining table', 'sale_unit' => 'pieces', 'quantity' => 2, 'price' => '320', 'displayed_on' => today()->toDateString(),
        ])->assertSessionHasNoErrors();

        expect($item->refresh()->item_name)->toBe('Oak dining table')
            ->and($item->quantity)->toBe(2)
            ->and($item->pieces)->toHaveCount(2);

        // Moved to the warehouse: the pieces are kept.
        $this->actingAs($this->admin)->put(route('showroom-display.status', $item), ['status' => 'removed', 'date' => today()->toDateString()])
            ->assertSessionHasNoErrors();

        $moved = StockItem::query()->where('showroom_display_item_id', $item->id)->sole();
        expect($moved->name)->toBe('Oak dining table')
            ->and($moved->quantity)->toBe(2)
            ->and($moved->pieces->map(fn ($piece) => [$piece->name, $piece->quantity])->all())->toBe([['Top', 1], ['Legs', 4]]);

        // And back on the floor.
        $this->actingAs($this->admin)->put(route('warehouse.stock.return-to-showroom', $moved), ['date' => today()->toDateString()])
            ->assertSessionHasNoErrors();

        expect($item->refresh()->status)->toBe(DisplayStatus::OnDisplay)->and($item->pieces)->toHaveCount(2);
    });

    test('customer goods, and a missing permission, are refused', function () {
        $goods = StockItem::factory()->customerGoods()->create(['quantity' => 2]);
        $payload = ['date' => today()->toDateString(), 'price' => '100'];

        $this->actingAs($this->admin)->put(route('warehouse.stock.put-in-showroom', $goods), $payload)->assertSessionHasErrors('status');

        $stock = stockOf(2);
        $noDisplayCreate = User::factory()->withRole(RoleName::Accounting)->create();
        $noDisplayCreate->givePermissionTo('warehouse.update');
        $noWarehouseUpdate = User::factory()->withRole(RoleName::Accounting)->create();
        $noWarehouseUpdate->givePermissionTo('showroom_display.create');

        $this->actingAs($noDisplayCreate)->put(route('warehouse.stock.put-in-showroom', $stock), $payload)->assertForbidden();
        $this->actingAs($noWarehouseUpdate)->put(route('warehouse.stock.put-in-showroom', $stock), $payload)->assertForbidden();

        expect($stock->refresh()->quantity)->toBe(2)->and(ShowroomDisplayItem::query()->count())->toBe(0);
    });
});
