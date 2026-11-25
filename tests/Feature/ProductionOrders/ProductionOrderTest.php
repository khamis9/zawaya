<?php

use App\Enums\ProductCategory;
use App\Enums\ProductionOrderStatus;
use App\Enums\ProductionOrderType;
use App\Enums\RoleName;
use App\Enums\SaleUnit;
use App\Models\Customer;
use App\Models\FurnitureModel;
use App\Models\FurnitureModelPiece;
use App\Models\Payment;
use App\Models\Preform;
use App\Models\PreformLine;
use App\Models\ProductionOrder;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
});

function orderSalesUser(): User
{
    return User::factory()->withRole(RoleName::Sales)->create();
}

function orderFactoryUser(): User
{
    return User::factory()->withRole(RoleName::Factory)->create();
}

/**
 * @param  array<string, mixed>  $attributes
 */
function lineOn(Preform $preform, array $attributes): PreformLine
{
    return $preform->lines()->create([
        'item_name' => 'Item',
        'quantity' => 1,
        'unit_price' => '100',
        'line_total' => '100',
        ...$attributes,
    ]);
}

describe('generating', function () {
    test('a living-room line becomes quantities per size, multiplied for a full set', function () {
        $model = FurnitureModel::factory()->livingRoom()->create();
        $preform = Preform::factory()->create();
        lineOn($preform, [
            'furniture_model_id' => $model->id,
            'item_name' => $model->name,
            'category' => ProductCategory::LivingRooms,
            'sale_unit' => SaleUnit::Set,
            'quantity' => 2,
            'color' => 'Sage',
            'notes' => 'Soft cushions',
        ]);

        $this->actingAs(orderSalesUser())
            ->post(route('production-orders.generate', $preform))
            ->assertInertiaFlash('toast.message', __('production_orders.toasts.generated', ['count' => 1]));

        $order = ProductionOrder::query()->sole();

        expect($order->type)->toBe(ProductionOrderType::LivingRoom)
            ->and($order->model_name)->toBe($model->name)
            ->and($order->color)->toBe('Sage')
            ->and($order->details)->toBe('Soft cushions')
            ->and($order->status())->toBe(ProductionOrderStatus::Draft)
            ->and($order->items->map(fn ($item) => [$item->size_type->value, $item->quantity])->all())
            ->toBe([['large', 2], ['medium', 2], ['small', 2], ['pouf', 2], ['chaise_longue', 2]]);
    });

    test('a living-room line sold by pieces counts only those pieces', function () {
        $model = FurnitureModel::factory()->livingRoom()->create();
        $large = $model->pieces->firstWhere('size_type.value', 'large');
        $preform = Preform::factory()->create();
        $line = lineOn($preform, ['furniture_model_id' => $model->id, 'category' => ProductCategory::LivingRooms, 'sale_unit' => SaleUnit::Pieces]);
        $line->pieces()->create(['furniture_model_piece_id' => $large->id, 'piece_name' => 'Large', 'size_type' => 'large', 'quantity' => 3, 'unit_price' => '10', 'line_total' => '30']);

        $this->actingAs(orderSalesUser())->post(route('production-orders.generate', $preform));

        expect(ProductionOrder::query()->sole()->items->map(fn ($item) => [$item->size_type->value, $item->quantity])->all())
            ->toBe([['large', 3]]);
    });

    test('pieces without a size follow the sizes as lines of their own', function (SaleUnit $unit) {
        $model = FurnitureModel::factory()->livingRoom()->create();
        $chairs = FurnitureModelPiece::factory()->for($model)->create(['name' => 'Chairs', 'size_type' => null, 'sort_order' => 9]);
        $large = $model->pieces()->where('size_type', 'large')->sole();
        $preform = Preform::factory()->create();
        $line = lineOn($preform, ['furniture_model_id' => $model->id, 'category' => ProductCategory::LivingRooms, 'sale_unit' => $unit, 'quantity' => $unit === SaleUnit::Set ? 2 : 1]);

        if ($unit === SaleUnit::Pieces) {
            $line->pieces()->create(['furniture_model_piece_id' => $chairs->id, 'piece_name' => 'Chairs', 'size_type' => null, 'quantity' => 2, 'unit_price' => '10', 'line_total' => '20']);
            $line->pieces()->create(['furniture_model_piece_id' => $large->id, 'piece_name' => 'Large', 'size_type' => 'large', 'quantity' => 2, 'unit_price' => '10', 'line_total' => '20']);
        }

        $this->actingAs(orderSalesUser())->post(route('production-orders.generate', $preform));

        $rows = ProductionOrder::query()->sole()->items->map(fn ($item) => [$item->size_type?->value, $item->name, $item->quantity])->all();

        expect($rows[0])->toBe(['large', null, 2])
            ->and(end($rows))->toBe([null, 'Chairs', 2])
            ->and($rows)->toHaveCount($unit === SaleUnit::Set ? 6 : 2);
    })->with([SaleUnit::Set, SaleUnit::Pieces]);

    test('a bedroom line becomes one box per piece', function () {
        $model = FurnitureModel::factory()->withPieces(['Bed', 'Wardrobe'])->create();
        $preform = Preform::factory()->create();
        lineOn($preform, ['furniture_model_id' => $model->id, 'category' => ProductCategory::Bedrooms, 'sale_unit' => SaleUnit::Set]);

        $this->actingAs(orderSalesUser())->post(route('production-orders.generate', $preform));

        $order = ProductionOrder::query()->sole();

        expect($order->type)->toBe(ProductionOrderType::Bedroom)
            ->and($order->items->pluck('name')->all())->toBe(['Bed', 'Wardrobe']);
    });

    test('custom lines and other categories become a generic list', function () {
        $preform = Preform::factory()->create();
        lineOn($preform, ['item_name' => 'Custom TV unit', 'quantity' => 2]);

        $this->actingAs(orderSalesUser())->post(route('production-orders.generate', $preform));

        $order = ProductionOrder::query()->sole();

        expect($order->type)->toBe(ProductionOrderType::Generic)
            ->and($order->items->map(fn ($item) => [$item->name, $item->quantity])->all())->toBe([['Custom TV unit', 2]]);
    });

    test('lines that already have an order are skipped', function () {
        $preform = Preform::factory()->create();
        $covered = lineOn($preform, ['item_name' => 'Covered']);
        lineOn($preform, ['item_name' => 'New']);
        ProductionOrder::factory()->for($preform)->create(['preform_line_id' => $covered->id]);
        $seller = orderSalesUser();

        $this->actingAs($seller)->post(route('production-orders.generate', $preform));

        expect(ProductionOrder::query()->count())->toBe(2);

        $this->actingAs($seller)
            ->post(route('production-orders.generate', $preform))
            ->assertInertiaFlash('toast.message', __('production_orders.errors.nothing_to_generate'));

        expect(ProductionOrder::query()->count())->toBe(2);
    });

    test('line ids survive a preform edit, so nothing is generated twice', function () {
        $seller = orderSalesUser();
        $customer = Customer::factory()->create();
        $payload = [
            'customer_id' => $customer->id,
            'seller_id' => $seller->id,
            'order_date' => '2026-11-01',
            'delivery_date' => '2026-12-01',
            'lines' => [['type' => 'custom', 'item_name' => 'Unit', 'quantity' => 1, 'unit_price' => '100']],
        ];
        $this->actingAs($seller)->post(route('preforms.store'), $payload);
        $preform = Preform::query()->sole();
        $this->actingAs($seller)->post(route('production-orders.generate', $preform));

        $payload['lines'][0]['id'] = $preform->lines->sole()->id;
        $payload['lines'][0]['unit_price'] = '200';
        $this->actingAs($seller)->put(route('preforms.update', $preform), $payload)->assertSessionHasNoErrors();

        $this->actingAs($seller)
            ->post(route('production-orders.generate', $preform))
            ->assertInertiaFlash('toast.message', __('production_orders.errors.nothing_to_generate'));
    });

    test('a read-only preform cannot get new orders', function () {
        $preform = Preform::factory()->archived()->create();
        lineOn($preform, []);

        $this->actingAs(orderSalesUser())
            ->post(route('production-orders.generate', $preform))
            ->assertInertiaFlash('toast.message', __('production_orders.errors.preform_read_only'));

        expect(ProductionOrder::query()->count())->toBe(0);
    });
});

describe('saving by hand', function () {
    test('an order can be added to a preform, with photos', function () {
        Storage::fake('public');
        $preform = Preform::factory()->create();

        $this->actingAs(orderSalesUser())
            ->post(route('production-orders.store', $preform), [
                'type' => 'generic',
                'model_name' => 'Extra shelf',
                'details' => 'Oak veneer',
                'items' => [['name' => 'Shelf', 'quantity' => 4]],
                'images' => [UploadedFile::fake()->image('one.jpg'), UploadedFile::fake()->image('two.jpg')],
            ])
            ->assertSessionHasNoErrors();

        $order = ProductionOrder::query()->sole();

        expect($order->preform_id)->toBe($preform->id)
            ->and($order->preform_line_id)->toBeNull()
            ->and($order->items->sole()->quantity)->toBe(4)
            ->and($order->getMedia('images'))->toHaveCount(2);
    });

    test('photos can be removed, and other records\' photos are out of reach', function () {
        Storage::fake('public');
        $order = ProductionOrder::factory()->create();
        $mine = $order->addMedia(UploadedFile::fake()->image('mine.jpg'))->toMediaCollection('images');
        $other = ProductionOrder::factory()->create();
        $theirs = $other->addMedia(UploadedFile::fake()->image('theirs.jpg'))->toMediaCollection('images');

        $this->actingAs(orderSalesUser())
            ->post(route('production-orders.update', $order), [
                '_method' => 'put',
                'model_name' => $order->model_name,
                'remove_images' => [$mine->id, $theirs->id],
            ])
            ->assertSessionHasNoErrors();

        expect($order->fresh()->getMedia('images'))->toHaveCount(0)
            ->and($other->fresh()->getMedia('images'))->toHaveCount(1);
    });

    test('a bedroom box keeps its photos on an edit, is sent with them and loses only the one removed', function () {
        Storage::fake('public');
        $order = ProductionOrder::factory()->create(['type' => ProductionOrderType::Bedroom]);
        $bed = $order->items()->create(['name' => 'Bed', 'quantity' => 1, 'position' => 0]);
        $wardrobe = $order->items()->create(['name' => 'Wardrobe', 'quantity' => 1, 'position' => 1]);
        $headboard = $bed->addMedia(UploadedFile::fake()->image('headboard.jpg'))->toMediaCollection('images');
        $legs = $bed->addMedia(UploadedFile::fake()->image('legs.jpg'))->toMediaCollection('images');
        $doors = $wardrobe->addMedia(UploadedFile::fake()->image('doors.jpg'))->toMediaCollection('images');
        $seller = orderSalesUser();

        // The edit sheet finds each box's saved photos by the box's id.
        $this->actingAs($seller)
            ->get(route('production-orders.show', $order))
            ->assertInertia(fn (Assert $page) => $page
                ->where('order.items.0.id', $bed->id)
                ->has('order.items.0.images', 2)
                ->where('order.items.1.id', $wardrobe->id)
                ->where('order.items.1.images.0.id', $doors->id));

        // The wardrobe's photo id sent with the bed is out of reach.
        $this->actingAs($seller)
            ->post(route('production-orders.update', $order), [
                '_method' => 'put',
                'model_name' => $order->model_name,
                'items' => [
                    ['id' => $bed->id, 'name' => 'Bed', 'quantity' => 1, 'remove_images' => [$legs->id, $doors->id]],
                    ['id' => $wardrobe->id, 'name' => 'Wardrobe', 'quantity' => 1],
                ],
            ])
            ->assertSessionHasNoErrors();

        expect($bed->fresh()->getMedia('images')->pluck('id')->all())->toBe([$headboard->id])
            ->and($wardrobe->fresh()->getMedia('images')->pluck('id')->all())->toBe([$doors->id]);
    });

    test('living-room sizes at zero are not stored', function () {
        $preform = Preform::factory()->create();

        $this->actingAs(orderSalesUser())
            ->post(route('production-orders.store', $preform), [
                'type' => 'living_room',
                'model_name' => 'Sofa set',
                'items' => [
                    ['size_type' => 'large', 'quantity' => 2],
                    ['size_type' => 'pouf', 'quantity' => 0],
                ],
            ])
            ->assertSessionHasNoErrors();

        expect(ProductionOrder::query()->sole()->items->pluck('size_type.value')->all())->toBe(['large']);
    });

    test('a living-room order takes pieces without a size beside the sizes', function () {
        $preform = Preform::factory()->create();
        $seller = orderSalesUser();

        $this->actingAs($seller)
            ->post(route('production-orders.store', $preform), [
                'type' => 'living_room',
                'model_name' => 'Sofa set',
                'items' => [
                    ['size_type' => 'large', 'quantity' => 1],
                    ['size_type' => null, 'name' => 'Chairs', 'quantity' => 4],
                    ['name' => 'Corner table', 'quantity' => 1],
                    ['name' => 'Footstool', 'quantity' => 0],
                ],
            ])
            ->assertSessionHasNoErrors();

        $order = ProductionOrder::query()->sole();
        [$large, $chairs, $table] = $order->items->all();

        expect($order->items->map(fn ($item) => [$item->size_type?->value, $item->name, $item->quantity])->all())
            ->toBe([['large', null, 1], [null, 'Chairs', 4], [null, 'Corner table', 1]]);

        // Edited: the chairs change, the table goes, the change is logged by name.
        $this->actingAs($seller)
            ->post(route('production-orders.update', $order), [
                '_method' => 'put',
                'model_name' => 'Sofa set',
                'items' => [
                    ['id' => $large->id, 'size_type' => 'large', 'quantity' => 1],
                    ['id' => $chairs->id, 'name' => 'Chairs', 'quantity' => 6],
                ],
            ])
            ->assertSessionHasNoErrors();

        $change = Activity::query()->where('log_name', 'production_orders')->where('event', 'updated')->sole();

        expect($order->items()->pluck('id')->all())->toBe([$large->id, $chairs->id])
            ->and($change->attribute_changes['attributes']['items'])->toContain('6 × Chairs')
            ->and($change->attribute_changes['old']['items'])->toContain('1 × Corner table');
    });

    test('a living-room row needs a size or a name, and a size appears once', function (array $items, string $error) {
        $this->actingAs(orderSalesUser())
            ->post(route('production-orders.store', Preform::factory()->create()), [
                'type' => 'living_room',
                'model_name' => 'Sofa set',
                'items' => $items,
            ])
            ->assertSessionHasErrors($error);

        expect(ProductionOrder::query()->count())->toBe(0);
    })->with([
        'neither' => [[['quantity' => 2]], 'items.0.name'],
        'the same size twice' => [[['size_type' => 'large', 'quantity' => 1], ['size_type' => 'large', 'quantity' => 2]], 'items.0.size_type'],
    ]);

    test('the factory sees pieces without a size with their quantity', function () {
        $order = ProductionOrder::factory()->sent()->create(['type' => ProductionOrderType::LivingRoom]);
        $order->items()->create(['name' => 'Chairs', 'quantity' => 4]);

        $this->actingAs(orderFactoryUser())
            ->get(route('production-orders.show', $order))
            ->assertInertia(fn (Assert $page) => $page
                ->where('factory_view', true)
                ->where('order.items.0.name', 'Chairs')
                ->where('order.items.0.size_type', null)
                ->where('order.items.0.quantity', 4));
    });

    test('a piece from another order is refused', function () {
        $foreign = ProductionOrder::factory()->create()->items()->create(['name' => 'Bed', 'quantity' => 1]);
        $order = ProductionOrder::factory()->create();

        $this->actingAs(orderSalesUser())
            ->post(route('production-orders.update', $order), [
                '_method' => 'put',
                'model_name' => $order->model_name,
                'items' => [['id' => $foreign->id, 'name' => 'Stolen', 'quantity' => 1]],
            ])
            ->assertSessionHasErrors(['items.0.id' => __('production_orders.errors.invalid_item')]);
    });

    test('customer and dates always come from the preform', function () {
        $preform = Preform::factory()->create(['delivery_date' => '2026-12-01']);
        $order = ProductionOrder::factory()->for($preform)->create();
        $seller = orderSalesUser();

        $preform->update(['delivery_date' => '2027-03-15']);

        $this->actingAs($seller)->get(route('production-orders.show', $order))
            ->assertInertia(fn (Assert $page) => $page
                ->where('order.delivery_date', '2027-03-15')
                ->where('order.customer_name', $preform->customer->name)
                ->where('order.preform_number', $preform->number));
    });

    test('an order on an archived preform or a cancelled order is read-only', function (callable $factory) {
        $order = $factory();

        $this->actingAs(orderSalesUser())
            ->put(route('production-orders.update', $order), ['model_name' => 'Changed'])
            ->assertInertiaFlash('toast.message', __('production_orders.errors.read_only'));

        expect($order->fresh()->model_name)->not->toBe('Changed');
    })->with([
        'archived preform' => [fn () => ProductionOrder::factory()->for(Preform::factory()->archived())->create()],
        'cancelled order' => [fn () => ProductionOrder::factory()->cancelled()->create()],
    ]);
});

describe('sending', function () {
    test('sending records who and when and is logged', function () {
        $seller = orderSalesUser();
        $order = ProductionOrder::factory()->create();

        $this->actingAs($seller)
            ->post(route('production-orders.send', $order))
            ->assertInertiaFlash('toast.message', __('production_orders.toasts.sent', ['name' => $order->model_name]));

        $order->refresh();

        expect($order->status())->toBe(ProductionOrderStatus::Sent)
            ->and($order->sent_by)->toBe($seller->id)
            ->and($order->sent_at)->not->toBeNull()
            ->and(Activity::query()->where('event', 'sent')->sole()->causer_id)->toBe($seller->id);
    });

    test('all drafts of a preform can be sent at once', function () {
        $preform = Preform::factory()->create();
        ProductionOrder::factory()->count(2)->for($preform)->create();

        $this->actingAs(orderSalesUser())->post(route('production-orders.send-all', $preform));

        expect(ProductionOrder::query()->whereNull('sent_at')->count())->toBe(0);
    });

    test('an order already sent cannot be sent again', function () {
        $order = ProductionOrder::factory()->sent()->create();
        $sentAt = $order->fresh()->sent_at;

        $this->actingAs(orderSalesUser())
            ->post(route('production-orders.send', $order))
            ->assertInertiaFlash('toast.message', __('production_orders.errors.cannot_send'));

        expect($order->fresh()->sent_at->equalTo($sentAt))->toBeTrue();
    });
});

describe('updated after sending', function () {
    test('a real change to a sent order flags it and is logged', function () {
        $order = ProductionOrder::factory()->sent()->create(['color' => 'Beige']);

        $this->actingAs(orderSalesUser())
            ->put(route('production-orders.update', $order), ['model_name' => $order->model_name, 'color' => 'Walnut'])
            ->assertSessionHasNoErrors();

        $entry = Activity::query()->where('event', 'updated')->where('subject_type', $order->getMorphClass())->sole();

        expect($order->fresh()->updated_after_sending_at)->not->toBeNull()
            ->and($entry->attribute_changes->toArray()['attributes']['color'])->toBe('Walnut');
    });

    test('saving a sent order unchanged does not flag it', function () {
        $order = ProductionOrder::factory()->sent()->create(['color' => 'Beige']);

        $this->actingAs(orderSalesUser())
            ->put(route('production-orders.update', $order), ['model_name' => $order->model_name, 'color' => 'Beige']);

        expect($order->fresh()->updated_after_sending_at)->toBeNull();
    });

    test('editing a draft does not flag it', function () {
        $order = ProductionOrder::factory()->create();

        $this->actingAs(orderSalesUser())
            ->put(route('production-orders.update', $order), ['model_name' => 'Renamed']);

        expect($order->fresh()->updated_after_sending_at)->toBeNull();
    });
});

describe('factory visibility', function () {
    test('the factory only lists sent orders, cancelled ones included, newest first', function () {
        ProductionOrder::factory()->create();
        ProductionOrder::factory()->cancelled()->create();
        $older = ProductionOrder::factory()->create(['sent_at' => now()->subDays(5)]);
        $cancelled = ProductionOrder::factory()->cancelled()->create(['sent_at' => now()->subDay()]);

        $this->actingAs(orderFactoryUser())->get(route('production-orders.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('production-orders/index')
                ->where('factory_view', true)
                ->has('orders.data', 2)
                ->where('orders.data.0.id', $cancelled->id)
                ->where('orders.data.0.status', 'cancelled')
                ->where('orders.data.1.id', $older->id));
    });

    test('a draft is not found for the factory', function () {
        $this->actingAs(orderFactoryUser())
            ->get(route('production-orders.show', ProductionOrder::factory()->create()))
            ->assertNotFound();
    });

    test('the factory gets no prices, preform ids, payments or phone numbers', function () {
        $customer = Customer::factory()->create(['phone' => '03123456']);
        $preform = Preform::factory()->for($customer)->create(['total' => '4321.00', 'subtotal' => '4321.00']);
        Payment::factory()->first()->for($preform)->create(['amount' => '1234', 'customer_id' => $customer->id]);
        $order = ProductionOrder::factory()->sent()->for($preform)->create();
        $factory = orderFactoryUser();

        $show = $this->actingAs($factory)->get(route('production-orders.show', $order));
        $list = $this->actingAs($factory)->get(route('production-orders.index'));

        $show->assertInertia(fn (Assert $page) => $page
            ->component('production-orders/show')
            ->where('factory_view', true)
            ->where('order.preform_number', $preform->number)
            ->where('order.customer_name', $customer->name)
            ->missing('order.preform_id')
            ->missing('order.customer_id')
            ->missing('order.customer_phone')
            ->missing('order.total')
            ->missing('order.created_by')
            ->missing('activity'));

        foreach ([$show->viewData('page')['props']['order'], $list->viewData('page')['props']['orders']] as $props) {
            expect(json_encode($props, JSON_UNESCAPED_UNICODE))
                ->not->toContain('4321')
                ->not->toContain('1234.00')
                ->not->toContain('03123456')
                ->not->toContain('"preform_id"');
        }
    });

    test('the factory can search by preform number and customer name, not phone', function () {
        $customer = Customer::factory()->create(['name' => 'Rami Haddad', 'phone' => '03123456']);
        $preform = Preform::factory()->for($customer)->create();
        ProductionOrder::factory()->sent()->for($preform)->create();
        ProductionOrder::factory()->sent()->create();
        $factory = orderFactoryUser();

        $this->actingAs($factory)->get(route('production-orders.index', ['search' => (string) $preform->number]))
            ->assertInertia(fn (Assert $page) => $page->has('orders.data', 1));

        $this->actingAs($factory)->get(route('production-orders.index', ['search' => 'haddad']))
            ->assertInertia(fn (Assert $page) => $page->has('orders.data', 1));

        $this->actingAs($factory)->get(route('production-orders.index', ['search' => '03123456']))
            ->assertInertia(fn (Assert $page) => $page->has('orders.data', 0));
    });

    test('the factory filters by type and delivery date', function () {
        $bedroom = ProductionOrder::factory()->sent()->for(Preform::factory()->state(['delivery_date' => '2027-01-10']))->create(['type' => ProductionOrderType::Bedroom]);
        ProductionOrder::factory()->sent()->for(Preform::factory()->state(['delivery_date' => '2026-12-01']))->create();
        $factory = orderFactoryUser();

        $this->actingAs($factory)->get(route('production-orders.index', ['filter' => ['type' => 'bedroom']]))
            ->assertInertia(fn (Assert $page) => $page->has('orders.data', 1)->where('orders.data.0.id', $bedroom->id));

        $this->actingAs($factory)->get(route('production-orders.index', ['filter' => ['delivery_from' => '2027-01-01']]))
            ->assertInertia(fn (Assert $page) => $page->has('orders.data', 1)->where('orders.data.0.id', $bedroom->id));
    });

    test('the factory cannot change, send or delete orders', function (string $method, string $route) {
        $order = ProductionOrder::factory()->sent()->create();

        $this->actingAs(orderFactoryUser())
            ->{$method}(route($route, $order), ['model_name' => 'Changed'])
            ->assertForbidden();
    })->with([
        'update' => ['put', 'production-orders.update'],
        'send' => ['post', 'production-orders.send'],
        'delete' => ['delete', 'production-orders.destroy'],
    ]);

    test('orders of a deleted preform disappear', function () {
        $preform = Preform::factory()->create();
        $order = ProductionOrder::factory()->for($preform)->create();
        $preform->delete();
        $seller = orderSalesUser();

        $this->actingAs($seller)->get(route('production-orders.show', $order))->assertNotFound();
        $this->actingAs($seller)->get(route('production-orders.index'))
            ->assertInertia(fn (Assert $page) => $page->has('orders.data', 0));
    });

    test('the preform page shows no deferred orders to those who may not see them', function () {
        $preform = Preform::factory()->create();
        ProductionOrder::factory()->for($preform)->create();

        $this->actingAs(User::factory()->withRole(RoleName::Accounting)->create())
            ->get(route('preforms.show', $preform))
            ->assertInertia(fn (Assert $page) => $page
                ->loadDeferredProps('default', fn (Assert $reload) => $reload->has('production_orders', 0)));
    });
});

describe('deleting', function () {
    test('two-step delete: archive, then only an admin purges', function () {
        Storage::fake('public');
        $admin = User::factory()->withRole(RoleName::Admin)->create();
        $order = ProductionOrder::factory()->create();

        $this->actingAs($admin)
            ->delete(route('production-orders.force-delete', $order))
            ->assertInertiaFlash('toast.message', __('common.archive_first'));

        $this->actingAs($admin)->delete(route('production-orders.destroy', $order));

        expect($order->fresh()->trashed())->toBeTrue();

        $this->actingAs($admin)->delete(route('production-orders.force-delete', $order));

        expect(ProductionOrder::withTrashed()->find($order->id))->toBeNull();
    });

    test('sales cannot delete orders', function () {
        $this->actingAs(orderSalesUser())
            ->delete(route('production-orders.destroy', ProductionOrder::factory()->create()))
            ->assertForbidden();
    });
});

describe('read-only preforms and lost files', function () {
    test('a sent order of a delivered preform can no longer be cancelled, and a draft no longer deleted', function () {
        $preform = Preform::factory()->archived()->create();
        $sent = ProductionOrder::factory()->for($preform)->sent()->create();
        $draft = ProductionOrder::factory()->for($preform)->create();
        $seller = orderSalesUser();

        $this->actingAs($seller)
            ->post(route('production-orders.cancel', $sent), ['reason' => 'Changed mind'])
            ->assertInertiaFlash('toast.message', __('production_orders.errors.cannot_cancel'));
        $this->actingAs(User::factory()->withRole(RoleName::Admin)->create())
            ->delete(route('production-orders.destroy', $draft))
            ->assertInertiaFlash('toast.message', __('production_orders.errors.preform_read_only'));

        expect($sent->fresh()->cancelled_at)->toBeNull()
            ->and($draft->fresh()->trashed())->toBeFalse();
    });

    test('a deleted draft is not restored next to the new order of its line', function () {
        $preform = Preform::factory()->create();
        $line = lineOn($preform, []);
        $old = ProductionOrder::factory()->for($preform)->create(['preform_line_id' => $line->id]);
        $old->delete();
        ProductionOrder::factory()->for($preform)->create(['preform_line_id' => $line->id]);

        $this->actingAs(User::factory()->withRole(RoleName::Admin)->create())
            ->put(route('production-orders.restore', $old))
            ->assertInertiaFlash('toast.message', __('production_orders.errors.line_has_order'));

        expect($old->fresh()->trashed())->toBeTrue();
    });

    test('purging a draft deletes its rows\' photos too', function () {
        Storage::fake('public');
        $order = ProductionOrder::factory()->create(['type' => ProductionOrderType::Bedroom]);
        $bed = $order->items()->create(['name' => 'Bed', 'quantity' => 1, 'position' => 0]);
        $bed->addMedia(UploadedFile::fake()->image('bed.jpg'))->toMediaCollection('images');
        $order->delete();

        $this->actingAs(User::factory()->withRole(RoleName::Admin)->create())
            ->delete(route('production-orders.force-delete', $order));

        expect(ProductionOrder::withTrashed()->find($order->id))->toBeNull()
            ->and(Media::query()->count())->toBe(0);
    });
});
