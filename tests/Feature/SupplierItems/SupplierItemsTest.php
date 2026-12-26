<?php

use App\Enums\RoleName;
use App\Models\Supplier;
use App\Models\SupplierItem;
use App\Models\SupplierOrder;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    Storage::fake('public');
    $this->travelTo('2026-11-10 09:00:00');
    $this->accounting = User::factory()->withRole(RoleName::Accounting)->create();
    $this->admin = User::factory()->withRole(RoleName::Admin)->create();
    $this->supplier = Supplier::factory()->create(['name' => 'Zahle Marble']);
});

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function itemPayload(Supplier $supplier, array $overrides = []): array
{
    return [
        'supplier_id' => $supplier->id,
        'name' => 'Marble tabletop',
        'category' => 'tables',
        'description' => 'Carrara, 3 cm',
        'buy_price' => '320',
        'wholesale_price' => '420',
        'retail_price' => '490',
        ...$overrides,
    ];
}

/**
 * @param  array<string, mixed>  $line
 * @return array<string, mixed>
 */
function itemOrderPayload(Supplier $supplier, array $line): array
{
    return [
        'supplier_id' => $supplier->id,
        'customer_id' => null,
        'preform_id' => null,
        'ordered_on' => '2026-11-09',
        'expected_on' => null,
        'voucher_number' => null,
        'notes' => null,
        'lines' => [['id' => null, 'description' => 'Marble tabletop', 'quantity' => 1, 'unit_price' => '320', ...$line]],
    ];
}

test('an item is added with its photo, edited, archived and restored', function () {
    $this->actingAs($this->admin)
        ->post(route('supplier-items.store'), itemPayload($this->supplier, ['images' => [UploadedFile::fake()->image('slab.jpg')]]))
        ->assertSessionHasNoErrors();

    $item = SupplierItem::query()->sole();

    expect($item)
        ->supplier_id->toBe($this->supplier->id)
        ->buy_price->toBe('320.00')
        ->and($item->getMedia('images'))->toHaveCount(1);

    $this->actingAs($this->admin)
        ->put(route('supplier-items.update', $item), itemPayload($this->supplier, ['name' => 'Marble top']))
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $this->actingAs($this->admin)->delete(route('supplier-items.archive', $item));
    expect($item->fresh())->name->toBe('Marble top')->archived_at->not->toBeNull();

    $this->actingAs($this->admin)->put(route('supplier-items.restore', $item));
    expect($item->fresh()->archived_at)->toBeNull();
});

test('an item can move to another supplier without touching old orders', function () {
    $item = SupplierItem::factory()->create(['supplier_id' => $this->supplier->id]);
    $other = Supplier::factory()->create();
    $this->actingAs($this->accounting)
        ->post(route('supplier-orders.store'), itemOrderPayload($this->supplier, ['supplier_item_id' => $item->id]))
        ->assertSessionHasNoErrors();
    $order = SupplierOrder::query()->sole();
    $total = $order->total;

    $this->actingAs($this->accounting)
        ->put(route('supplier-items.update', $item), itemPayload($other))
        ->assertSessionHasNoErrors();

    expect($item->fresh()->supplier_id)->toBe($other->id)
        ->and($order->fresh()->total)->toBe($total);

    // The old order stays editable with its line kept.
    $line = $order->lines()->sole();
    $this->actingAs($this->accounting)
        ->put(route('supplier-orders.update', $order), itemOrderPayload($this->supplier, ['id' => $line->id, 'supplier_item_id' => $item->id]))
        ->assertSessionHasNoErrors();

    // A new line still only takes the order's own supplier's items.
    $this->actingAs($this->accounting)
        ->post(route('supplier-orders.store'), itemOrderPayload($this->supplier, ['supplier_item_id' => $item->id]))
        ->assertSessionHasErrors('lines.0.supplier_item_id');
});

test('the list searches by item and supplier name and hides archived items', function () {
    SupplierItem::factory()->create(['supplier_id' => $this->supplier->id, 'name' => 'Worktop']);
    SupplierItem::factory()->create(['name' => 'Velvet fabric']);
    SupplierItem::factory()->archived()->create(['supplier_id' => $this->supplier->id, 'name' => 'Old slab']);

    $this->actingAs($this->accounting)
        ->get(route('supplier-items.index', ['search' => 'zahle worktop']))
        ->assertInertia(fn (Assert $page) => $page->has('items.data', 1)->where('items.data.0.name', 'Worktop'));

    $this->actingAs($this->accounting)
        ->get(route('supplier-items.index'))
        ->assertInertia(fn (Assert $page) => $page->has('items.data', 2));
});

test('the picker offers the chosen supplier\'s active items', function () {
    SupplierItem::factory()->create(['supplier_id' => $this->supplier->id, 'name' => 'Worktop']);
    SupplierItem::factory()->archived()->create(['supplier_id' => $this->supplier->id]);
    SupplierItem::factory()->create();

    $this->actingAs($this->accounting)
        ->getJson(route('supplier-items.search', ['supplier_id' => $this->supplier->id]))
        ->assertOk()
        ->assertJsonCount(1)
        ->assertJsonPath('0.name', 'Worktop');
});

describe('prices', function () {
    test('who sees which', function (RoleName $role, bool $seesBuy) {
        SupplierItem::factory()->create(['supplier_id' => $this->supplier->id]);

        $this->actingAs(User::factory()->withRole($role)->create())
            ->get(route('supplier-items.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('items.data.0.retail_price', '170.00')
                ->when($seesBuy, fn (Assert $page) => $page->where('items.data.0.buy_price', '100.00'))
                ->when(! $seesBuy, fn (Assert $page) => $page->missing('items.data.0.buy_price')));
    })->with([
        // Accounting sees supplier orders, so the buy price; sales does not.
        'accounting' => [RoleName::Accounting, true],
        'sales' => [RoleName::Sales, false],
        'admin' => [RoleName::Admin, true],
    ]);

    test('without models.view the sale prices are absent and an edit keeps them', function () {
        $item = SupplierItem::factory()->create(['supplier_id' => $this->supplier->id]);
        $buyer = User::factory()->create();
        $buyer->givePermissionTo(['supplier_items.view', 'supplier_items.update', 'supplier_orders.view']);

        $this->actingAs($buyer)
            ->get(route('supplier-items.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('items.data.0.buy_price', '100.00')
                ->missing('items.data.0.retail_price')
                ->missing('items.data.0.wholesale_price'));

        $this->actingAs($buyer)
            ->put(route('supplier-items.update', $item), itemPayload($this->supplier, ['retail_price' => '1']))
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        expect($item->fresh())->retail_price->toBe('170.00')->buy_price->toBe('320.00');
    });

    test('sales may look but not change', function () {
        $item = SupplierItem::factory()->create(['supplier_id' => $this->supplier->id]);
        $sales = User::factory()->withRole(RoleName::Sales)->create();

        $this->actingAs($sales)->post(route('supplier-items.store'), itemPayload($this->supplier))->assertForbidden();
        $this->actingAs($sales)->put(route('supplier-items.update', $item), itemPayload($this->supplier))->assertForbidden();
        $this->actingAs($sales)->delete(route('supplier-items.archive', $item))->assertForbidden();
    });
});

describe('on a supplier order', function () {
    test('picking an item copies its photo onto the line', function () {
        $item = SupplierItem::factory()->create(['supplier_id' => $this->supplier->id]);
        $item->addMedia(UploadedFile::fake()->image('slab.jpg'))->usingName('slab')->toMediaCollection('images');

        $this->actingAs($this->accounting)
            ->post(route('supplier-orders.store'), itemOrderPayload($this->supplier, ['supplier_item_id' => $item->id]))
            ->assertSessionHasNoErrors();

        $line = SupplierOrder::query()->sole()->lines()->sole();

        expect($line->supplier_item_id)->toBe($item->id)
            ->and($line->getMedia('images')->pluck('name')->all())->toBe(['slab']);
    });

    test('an archived item or another supplier\'s item is refused', function (Closure $item) {
        $this->actingAs($this->accounting)
            ->post(route('supplier-orders.store'), itemOrderPayload($this->supplier, ['supplier_item_id' => $item($this)->id]))
            ->assertSessionHasErrors('lines.0.supplier_item_id');
    })->with([
        'archived' => [fn (object $test) => SupplierItem::factory()->archived()->create(['supplier_id' => $test->supplier->id])],
        'other supplier' => [fn () => SupplierItem::factory()->create()],
    ]);

    test('an item that was ordered can be archived but not deleted for good', function () {
        $used = SupplierItem::factory()->archived()->create(['supplier_id' => $this->supplier->id]);
        $unused = SupplierItem::factory()->archived()->create(['supplier_id' => $this->supplier->id]);
        $used->forceFill(['archived_at' => null])->save();
        $this->actingAs($this->accounting)->post(route('supplier-orders.store'), itemOrderPayload($this->supplier, ['supplier_item_id' => $used->id]));
        $used->forceFill(['archived_at' => now()])->save();

        $this->actingAs($this->admin)->delete(route('supplier-items.force-delete', $used));
        $this->actingAs($this->admin)->delete(route('supplier-items.force-delete', $unused));

        expect(SupplierItem::query()->pluck('id')->all())->toBe([$used->id]);
    });
});

test('the supplier page lists its items', function () {
    SupplierItem::factory()->create(['supplier_id' => $this->supplier->id, 'name' => 'Worktop']);

    $this->actingAs($this->accounting)
        ->get(route('suppliers.show', $this->supplier))
        ->assertInertia(fn (Assert $page) => $page->has('items', 1)->where('items.0.name', 'Worktop'));
});
