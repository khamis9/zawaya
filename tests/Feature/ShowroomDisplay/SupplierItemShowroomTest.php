<?php

use App\Enums\DisplayStatus;
use App\Enums\RoleName;
use App\Models\Customer;
use App\Models\ShowroomDisplayItem;
use App\Models\StockItem;
use App\Models\SupplierItem;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
});

it('puts a supplier item on display at its retail price, with no model', function () {
    $supplierItem = SupplierItem::factory()->create(['name' => 'Brass legs', 'retail_price' => '450.00']);

    $this->actingAs(User::factory()->withRole(RoleName::Sales)->create())
        ->post(route('supplier-items.add-to-showroom', $supplierItem))
        ->assertRedirect();

    $item = ShowroomDisplayItem::query()->sole();

    expect($item->furniture_model_id)->toBeNull()
        ->and($item->supplier_item_id)->toBe($supplierItem->id)
        ->and($item->status)->toBe(DisplayStatus::OnDisplay)
        ->and($item->displayed_on->toDateString())->toBe(today()->toDateString())
        ->and($item->price)->toBe('450.00')
        ->and($item->notes)->toBeNull()
        ->and($item->pieces)->toBeEmpty();
});

it('prices the item at 0 when the supplier item has no retail price', function () {
    $supplierItem = SupplierItem::factory()->create(['retail_price' => null]);

    $this->actingAs(User::factory()->withRole(RoleName::Sales)->create())
        ->post(route('supplier-items.add-to-showroom', $supplierItem));

    expect(ShowroomDisplayItem::query()->sole()->price)->toBe('0.00');
});

it('refuses an archived supplier item and one without the showroom permission', function () {
    $archived = SupplierItem::factory()->create(['archived_at' => now()]);
    $active = SupplierItem::factory()->create();

    $this->actingAs(User::factory()->withRole(RoleName::Sales)->create())
        ->post(route('supplier-items.add-to-showroom', $archived))
        ->assertRedirect();

    $this->actingAs(User::factory()->withRole(RoleName::Accounting)->create())
        ->post(route('supplier-items.add-to-showroom', $active))
        ->assertForbidden();

    expect(ShowroomDisplayItem::query()->count())->toBe(0);
});

it('sells and moves to the warehouse a supplier item on display, with no model', function () {
    $seller = User::factory()->withRole(RoleName::Sales)->create();
    $supplierItem = SupplierItem::factory()->create(['name' => 'Brass legs']);
    $this->actingAs($seller)->post(route('supplier-items.add-to-showroom', $supplierItem));
    $item = ShowroomDisplayItem::query()->sole();

    $this->actingAs($seller)
        ->put(route('showroom-display.status', $item), ['status' => 'sold', 'date' => today()->toDateString(), 'customer_id' => Customer::factory()->create()->id])
        ->assertRedirect();

    expect($item->refresh()->status)->toBe(DisplayStatus::Sold);

    $other = ShowroomDisplayItem::factory()->create(['furniture_model_id' => null, 'supplier_item_id' => $supplierItem->id, 'status' => DisplayStatus::OnDisplay]);

    $this->actingAs($seller)
        ->put(route('showroom-display.status', $other), ['status' => 'removed', 'date' => today()->toDateString()])
        ->assertRedirect();

    $stock = StockItem::query()->sole();

    expect($stock->furniture_model_id)->toBeNull()
        ->and($stock->name)->toBe('Brass legs')
        ->and($stock->pieces->pluck('name')->all())->toBe(['Brass legs'])
        ->and($other->refresh()->stock_item_id)->toBe($stock->id);
});

it('lists and opens a supplier item on display by its name', function () {
    $seller = User::factory()->withRole(RoleName::Sales)->create();
    $supplierItem = SupplierItem::factory()->create(['name' => 'Brass legs']);
    $this->actingAs($seller)->post(route('supplier-items.add-to-showroom', $supplierItem));
    $item = ShowroomDisplayItem::query()->sole();

    $this->actingAs($seller)
        ->get(route('showroom-display.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('items.data.0.model', null)
            ->where('items.data.0.supplier_item.name', 'Brass legs'));

    $this->actingAs($seller)
        ->get(route('showroom-display.show', $item))
        ->assertOk();
});
