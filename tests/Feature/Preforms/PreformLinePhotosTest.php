<?php

use App\Actions\Media\CopyLinePhotos;
use App\Enums\ProductionOrderType;
use App\Enums\RoleName;
use App\Models\Customer;
use App\Models\Preform;
use App\Models\PreformLine;
use App\Models\ProductionOrder;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    Storage::fake('public');
    $this->seller = User::factory()->withRole(RoleName::Sales)->create();
    $this->customer = Customer::factory()->create();
});

/**
 * An "other" item, optionally with a category and photo changes.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function otherItem(string $name, array $overrides = []): array
{
    return ['type' => 'custom', 'item_name' => $name, 'quantity' => 1, 'unit_price' => '500', ...$overrides];
}

/**
 * @param  list<array<string, mixed>>  $lines
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function photoPreformPayload(Customer $customer, User $seller, array $lines, array $overrides = []): array
{
    return [
        'customer_id' => $customer->id,
        'seller_id' => $seller->id,
        'order_date' => '2026-11-01',
        'delivery_date' => '2026-12-01',
        'lines' => $lines,
        ...$overrides,
    ];
}

function photo(string $name): UploadedFile
{
    return UploadedFile::fake()->image($name);
}

/**
 * @return list<string>
 */
function photoNames(PreformLine|ProductionOrder $record): array
{
    return $record->fresh()->getMedia('images')->pluck('name')->sort()->values()->all();
}

/**
 * A saved preform with one "other" item holding the given photos.
 *
 * @param  list<string>  $photos
 */
function preformWithPhotos(object $test, array $photos): Preform
{
    $test->actingAs($test->seller)
        ->post(route('preforms.store'), photoPreformPayload($test->customer, $test->seller, [
            otherItem('Corner sofa', ['images' => array_map(photo(...), $photos)]),
        ], ['photo_count' => count($photos)]))
        ->assertSessionHasNoErrors();

    return Preform::query()->latest('id')->firstOrFail();
}

describe('lines', function () {
    test('a preform can be made only of other items, each with a category', function () {
        $this->actingAs($this->seller)
            ->post(route('preforms.store'), photoPreformPayload($this->customer, $this->seller, [
                otherItem('Corner sofa', ['category' => 'living_rooms', 'quantity' => 2]),
                otherItem('Kids bed', ['category' => 'bedrooms']),
                otherItem('Shelf'),
            ]))
            ->assertSessionHasNoErrors();

        $preform = Preform::query()->latest('id')->firstOrFail();

        expect($preform->lines->pluck('category')->all())
            ->toBe(['living_rooms', 'bedrooms', null]);

        $this->actingAs($this->seller)->post(route('production-orders.generate', $preform));

        $orders = $preform->productionOrders()->with('items')->orderBy('id')->get();

        expect($orders->pluck('type')->all())
            ->toBe([ProductionOrderType::LivingRoom, ProductionOrderType::Bedroom, ProductionOrderType::Generic])
            // A living room with no pieces is one named row, not an empty order.
            ->and($orders[0]->items->map->only('name', 'size_type', 'quantity')->all())
            ->toBe([['name' => 'Corner sofa', 'size_type' => null, 'quantity' => 2]])
            ->and($orders[1]->items->pluck('name')->all())->toBe(['Kids bed']);
    });

    test('a preform needs at least one line, in either language', function (bool $arabic, string $message) {
        $seller = $arabic ? User::factory()->withRole(RoleName::Sales)->arabic()->create() : $this->seller;

        $this->actingAs($seller)
            ->post(route('preforms.store'), photoPreformPayload($this->customer, $seller, []))
            ->assertSessionHasErrors(['lines' => $message]);

        expect(Preform::query()->count())->toBe(0);
    })->with([
        'English' => [false, 'Add at least one item to the preform.'],
        'Arabic' => [true, 'أضف صنفاً واحداً على الأقل إلى البروفورما.'],
    ]);
});

describe('line photos', function () {
    test('photos stay with their line when lines are added and reordered', function () {
        $preform = preformWithPhotos($this, ['tv-front.jpg', 'tv-side.jpg']);
        $tv = $preform->lines()->firstOrFail();
        $other = Preform::factory()->create()->lines()
            ->create(['item_name' => 'Elsewhere', 'quantity' => 1, 'unit_price' => '1', 'line_total' => '1'])
            ->addMedia(photo('stranger.jpg'))
            ->toMediaCollection('images');
        $front = $tv->getMedia('images')->firstWhere('name', 'tv-front');

        // A new line goes first; the TV unit moves to the second place, loses
        // one photo and gains one. Another line's photo id is out of reach.
        $this->actingAs($this->seller)
            ->put(route('preforms.update', $preform), photoPreformPayload($this->customer, $this->seller, [
                otherItem('Dining table', ['images' => [photo('table.jpg')]]),
                otherItem('Corner sofa', [
                    'id' => $tv->id,
                    'images' => [photo('tv-measures.jpg')],
                    'remove_images' => [$front->id, $other->id],
                ]),
            ], ['photo_count' => 2]))
            ->assertSessionHasNoErrors();

        $table = $preform->lines()->where('item_name', 'Dining table')->firstOrFail();

        expect(photoNames($tv))->toBe(['tv-measures', 'tv-side'])
            ->and(photoNames($table))->toBe(['table'])
            ->and(Media::query()->find($other->id))->not->toBeNull();

        $this->actingAs($this->seller)
            ->get(route('preforms.show', $preform))
            ->assertInertia(fn (Assert $page) => $page
                ->where('preform.lines.0.id', $table->id)
                ->has('preform.lines.0.images', 1)
                ->has('preform.lines.1.images', 2));

        // Removing the line removes its photos.
        $this->actingAs($this->seller)
            ->put(route('preforms.update', $preform), photoPreformPayload($this->customer, $this->seller, [
                otherItem('Dining table', ['id' => $table->id]),
            ]))
            ->assertSessionHasNoErrors();

        expect(PreformLine::query()->find($tv->id))->toBeNull()
            ->and(Media::query()->where('model_type', $tv->getMorphClass())->where('model_id', $tv->id)->count())->toBe(0);
    });

    test('a line holds at most 8 photos', function () {
        $preform = preformWithPhotos($this, ['1.jpg', '2.jpg', '3.jpg', '4.jpg', '5.jpg', '6.jpg']);
        $line = $preform->lines()->firstOrFail();

        $this->actingAs($this->seller)
            ->put(route('preforms.update', $preform), photoPreformPayload($this->customer, $this->seller, [
                otherItem('Corner sofa', ['id' => $line->id, 'images' => [photo('7.jpg'), photo('8.jpg'), photo('9.jpg')]]),
            ], ['photo_count' => 3]))
            ->assertSessionHasErrors(['lines.0.images' => 'A line can hold at most 8 photos.']);

        expect(photoNames($line))->toHaveCount(6);
    });

    test('a save is refused when photos the browser sent did not arrive', function () {
        $this->actingAs($this->seller)
            ->post(route('preforms.store'), photoPreformPayload($this->customer, $this->seller, [
                otherItem('Corner sofa', ['images' => [photo('one.jpg')]]),
            ], ['photo_count' => 3]))
            ->assertSessionHasErrors(['lines' => __('preforms.errors.photos_lost')]);

        expect(Preform::query()->count())->toBe(0);
    });
});

describe('photos on production orders', function () {
    test('generating an order copies the line photos for the factory', function () {
        $preform = preformWithPhotos($this, ['measures.jpg', 'fabric.jpg']);
        $line = $preform->lines()->firstOrFail();

        $this->actingAs($this->seller)->post(route('production-orders.generate', $preform));

        $order = ProductionOrder::query()->where('preform_line_id', $line->id)->firstOrFail();

        expect(photoNames($order))->toBe(['fabric', 'measures'])
            ->and(photoNames($line))->toBe(['fabric', 'measures']);

        $order->forceFill(['sent_at' => now()])->save();

        $this->actingAs(User::factory()->withRole(RoleName::Factory)->create())
            ->get(route('production-orders.show', $order))
            ->assertInertia(fn (Assert $page) => $page->has('order.images', 2));
    });

    test('photos changed on the line reach its draft order, not what the showroom removed or added', function () {
        $preform = preformWithPhotos($this, ['first.jpg', 'second.jpg']);
        $line = $preform->lines()->firstOrFail();
        $this->actingAs($this->seller)->post(route('production-orders.generate', $preform));
        $order = ProductionOrder::query()->where('preform_line_id', $line->id)->firstOrFail();

        // The showroom drops one copy and adds a photo of its own to the order.
        $order->getMedia('images')->firstWhere('name', 'second')->delete();
        $order->addMedia(photo('by-hand.jpg'))->toMediaCollection('images');
        $first = $line->getMedia('images')->firstWhere('name', 'first');
        $second = $line->getMedia('images')->firstWhere('name', 'second');

        $this->actingAs($this->seller)
            ->put(route('preforms.update', $preform), photoPreformPayload($this->customer, $this->seller, [
                otherItem('Corner sofa', ['id' => $line->id, 'images' => [photo('third.jpg')], 'remove_images' => [$first->id]]),
            ], ['photo_count' => 1]))
            ->assertSessionHasNoErrors();

        $order->refresh();

        expect(photoNames($order))->toBe(['by-hand', 'third'])
            ->and(photoNames($line))->toBe(['second', 'third'])
            ->and($order->getMedia('images')->firstWhere('name', 'third')->getCustomProperty(CopyLinePhotos::SOURCE))
            ->toBe($line->fresh()->getMedia('images')->firstWhere('name', 'third')->id)
            ->and($order->review_flagged_at)->toBeNull()
            ->and($second->fresh())->not->toBeNull();
    });

    test('photos changed on the line reach its sent order too', function () {
        $preform = preformWithPhotos($this, ['first.jpg']);
        $line = $preform->lines()->firstOrFail();
        $this->actingAs($this->seller)->post(route('production-orders.generate', $preform));
        $order = ProductionOrder::query()->where('preform_line_id', $line->id)->firstOrFail();
        $order->forceFill(['sent_at' => now()])->save();

        $this->actingAs($this->seller)
            ->put(route('preforms.update', $preform), photoPreformPayload($this->customer, $this->seller, [
                otherItem('Corner sofa', [
                    'id' => $line->id,
                    'images' => [photo('second.jpg')],
                    'remove_images' => [$line->getMedia('images')->sole()->id],
                ]),
            ], ['photo_count' => 1]))
            ->assertSessionHasNoErrors();

        expect(photoNames($order))->toBe(['second'])
            ->and($order->fresh()->updated_after_sending_at)->not->toBeNull()
            ->and($order->fresh()->needsReview())->toBeFalse();
    });

    test('an arrived order keeps its photos and is flagged for review until the change is undone', function () {
        $preform = preformWithPhotos($this, ['first.jpg']);
        $line = $preform->lines()->firstOrFail();
        $this->actingAs($this->seller)->post(route('production-orders.generate', $preform));
        $order = ProductionOrder::query()->where('preform_line_id', $line->id)->firstOrFail();
        $order->forceFill(['sent_at' => now(), 'warehouse_state' => 'arrived'])->save();

        $this->actingAs($this->seller)
            ->put(route('preforms.update', $preform), photoPreformPayload($this->customer, $this->seller, [
                otherItem('Corner sofa', ['id' => $line->id, 'images' => [photo('second.jpg')]]),
            ], ['photo_count' => 1]))
            ->assertSessionHasNoErrors();

        expect(photoNames($order))->toBe(['first'])
            ->and($order->fresh()->review_flagged_at)->not->toBeNull();

        $this->actingAs($this->seller)
            ->get(route('production-orders.show', $order))
            ->assertInertia(fn (Assert $page) => $page
                ->where('order.review.changes', [['kind' => 'photos_added', 'new' => 1]]));

        // Taking the new photo off again puts the line back as it was.
        $added = $line->fresh()->getMedia('images')->firstWhere('name', 'second');

        $this->actingAs($this->seller)
            ->put(route('preforms.update', $preform), photoPreformPayload($this->customer, $this->seller, [
                otherItem('Corner sofa', ['id' => $line->id, 'remove_images' => [$added->id]]),
            ]))
            ->assertSessionHasNoErrors();

        expect($order->fresh()->review_flagged_at)->toBeNull()
            ->and(photoNames($order))->toBe(['first']);

        // Removing a photo the order was made with flags it too.
        $first = $line->fresh()->getMedia('images')->firstWhere('name', 'first');

        $this->actingAs($this->seller)
            ->put(route('preforms.update', $preform), photoPreformPayload($this->customer, $this->seller, [
                otherItem('Corner sofa', ['id' => $line->id, 'remove_images' => [$first->id]]),
            ]))
            ->assertSessionHasNoErrors();

        expect(photoNames($order))->toBe(['first']);

        $this->actingAs($this->seller)
            ->get(route('production-orders.show', $order))
            ->assertInertia(fn (Assert $page) => $page
                ->where('order.review.changes', [['kind' => 'photos_removed', 'old' => 1]]));
    });
});

describe('printing', function () {
    test('the customer preform never prints line photos; the production order does', function () {
        $preform = preformWithPhotos($this, ['measures.jpg']);
        $line = $preform->lines()->firstOrFail();
        $linePhoto = pathinfo($line->getMedia('images')->firstOrFail()->file_name, PATHINFO_FILENAME);

        $this->actingAs($this->seller)
            ->get(route('print.preform', $preform))
            ->assertOk()
            ->assertSee('Corner sofa')
            ->assertDontSee($linePhoto);

        $this->actingAs($this->seller)->post(route('production-orders.generate', $preform));
        $order = ProductionOrder::query()->where('preform_line_id', $line->id)->firstOrFail();
        $copy = pathinfo($order->getMedia('images')->firstOrFail()->file_name, PATHINFO_FILENAME);

        $this->actingAs($this->seller)
            ->get(route('print.production-order', $order))
            ->assertOk()
            ->assertSee($copy);
    });
});
