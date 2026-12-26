<?php

use App\Enums\NotificationType;
use App\Enums\ProductionOrderType;
use App\Enums\RoleName;
use App\Models\Customer;
use App\Models\FurnitureModel;
use App\Models\FurnitureModelPiece;
use App\Models\Preform;
use App\Models\ProductionOrder;
use App\Models\User;
use App\Notifications\AppNotification;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    Storage::fake('public');
    Notification::fake();
    $this->seller = User::factory()->withRole(RoleName::Sales)->create();
    $this->factory = User::factory()->withRole(RoleName::Factory)->create();
    $this->customer = Customer::factory()->create();
});

/**
 * Save a preform of one line through the form.
 *
 * @param  array<string, mixed>  $line
 */
function saveLine(object $test, array $line, ?Preform $preform = null): void
{
    $payload = [
        'customer_id' => $test->customer->id,
        'seller_id' => $test->seller->id,
        'order_date' => '2026-11-01',
        'delivery_date' => '2026-12-01',
        'lines' => [$preform === null ? $line : [...$line, 'id' => $preform->lines()->sole()->id]],
    ];

    $request = $test->actingAs($test->seller);
    $response = $preform === null
        ? $request->post(route('preforms.store'), $payload)
        : $request->put(route('preforms.update', $preform), $payload);

    $response->assertSessionHasNoErrors();
}

/**
 * A preform of one line with its generated order, sent unless told otherwise.
 *
 * @param  array<string, mixed>  $line
 * @return array{0: Preform, 1: ProductionOrder}
 */
function orderedLine(object $test, array $line, bool $sent = true): array
{
    saveLine($test, $line);
    $preform = Preform::query()->sole();
    $test->actingAs($test->seller)->post(route('production-orders.generate', $preform));
    $order = ProductionOrder::query()->sole();

    if ($sent) {
        $order->forceFill(['sent_at' => now()])->save();
    }

    return [$preform, $order];
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function deskLine(array $overrides = []): array
{
    return ['type' => 'custom', 'item_name' => 'Desk', 'quantity' => 2, 'unit_price' => '200', 'color' => 'Beige', 'notes' => 'Oak', 'remarks' => 'Call first', ...$overrides];
}

/**
 * A bedroom model with these pieces (name => standard length) and a photo.
 *
 * @param  array<string, int|null>  $pieces
 */
function modelWithPieces(string $name, array $pieces): FurnitureModel
{
    $model = FurnitureModel::factory()->create(['name' => $name]);
    $order = 0;

    foreach ($pieces as $piece => $length) {
        FurnitureModelPiece::factory()->for($model)->create(['name' => $piece, 'size_type' => null, 'length_cm' => $length, 'depth_cm' => null, 'sort_order' => $order++]);
    }

    $model->addMedia(UploadedFile::fake()->image(strtolower($name).'.jpg'))->toMediaCollection('photo');

    return $model;
}

/**
 * @param  array<string, int>  $pieces  name => quantity
 * @return array<string, mixed>
 */
function piecesLine(FurnitureModel $model, array $pieces): array
{
    return [
        'type' => 'catalog',
        'furniture_model_id' => $model->id,
        'sale_unit' => 'pieces',
        'pieces' => array_map(fn (string $name): array => [
            'piece_id' => $model->pieces()->where('name', $name)->sole()->id,
            'quantity' => $pieces[$name],
            'unit_price' => '100',
        ], array_keys($pieces)),
    ];
}

/**
 * @return array<string, int>
 */
function rowQuantities(ProductionOrder $order): array
{
    return $order->items()->get()->pluck('quantity', 'name')->all();
}

function updatedEntries(ProductionOrder $order): int
{
    return Activity::query()->where('subject_type', $order->getMorphClass())->where('event', 'updated')->count();
}

test('a quantity change updates a sent order, marks it and notifies the factory once', function () {
    [$preform, $order] = orderedLine($this, deskLine());

    saveLine($this, deskLine(['quantity' => 3]), $preform);

    $order->refresh();
    $entry = Activity::query()->where('subject_type', $order->getMorphClass())->where('event', 'updated')->sole();

    expect(rowQuantities($order))->toBe(['Desk' => 3])
        ->and($order->updated_after_sending_at)->not->toBeNull()
        ->and($order->needsReview())->toBeFalse()
        ->and($entry->attribute_changes->toArray())->toEqual(['attributes' => ['items' => '3 × Desk'], 'old' => ['items' => '2 × Desk']]);

    Notification::assertSentToTimes($this->factory, AppNotification::class, 1);
    Notification::assertSentTo($this->factory, fn (AppNotification $n): bool => $n->type === NotificationType::ProductionOrderUpdated
        && ! str_contains((string) json_encode($n->params), '200'));
});

test('only the fields that changed on the line are overwritten', function () {
    [$preform, $order] = orderedLine($this, deskLine());
    $order->update(['details' => 'Walnut, typed on the order']);

    saveLine($this, deskLine(['color' => 'Green']), $preform);

    expect($order->refresh()->only('model_name', 'color', 'details', 'remarks'))
        ->toBe(['model_name' => 'Desk', 'color' => 'Green', 'details' => 'Walnut, typed on the order', 'remarks' => 'Call first'])
        ->and(rowQuantities($order))->toBe(['Desk' => 2])
        ->and($order->updated_after_sending_at)->not->toBeNull();
});

test('a measurement, notes and rows typed on the order survive a change of pieces', function () {
    $model = modelWithPieces('Milano', ['Bed' => 200, 'Wardrobe' => 240, 'Mirror' => null]);
    [$preform, $order] = orderedLine($this, piecesLine($model, ['Bed' => 1, 'Wardrobe' => 1]));
    $order->items()->where('name', 'Bed')->sole()->update(['length_cm' => 215, 'notes' => 'High back']);
    $order->items()->create(['name' => 'Bench', 'quantity' => 1, 'position' => 9]);

    saveLine($this, piecesLine($model, ['Bed' => 2, 'Mirror' => 1]), $preform);

    $bed = $order->items()->where('name', 'Bed')->sole();

    expect(rowQuantities($order))->toBe(['Bed' => 2, 'Mirror' => 1, 'Bench' => 1])
        ->and($bed->length_cm)->toBe(215)
        ->and($bed->notes)->toBe('High back');
});

test('another model swaps the name, the rows and the photo', function () {
    $milano = modelWithPieces('Milano', ['Bed' => 200, 'Wardrobe' => 240]);
    $roma = modelWithPieces('Roma', ['Bed' => 180, 'Mirror' => null]);
    [$preform, $order] = orderedLine($this, piecesLine($milano, ['Bed' => 1, 'Wardrobe' => 1]));
    $order->addMedia(UploadedFile::fake()->image('by-hand.jpg'))->toMediaCollection('images');

    saveLine($this, piecesLine($roma, ['Bed' => 1, 'Mirror' => 2]), $preform);

    $order = $order->fresh();

    expect($order->model_name)->toBe('Roma')
        ->and(rowQuantities($order))->toBe(['Bed' => 1, 'Mirror' => 2])
        // The catalog measurement nobody typed over is the new model's.
        ->and($order->items()->where('name', 'Bed')->sole()->length_cm)->toBe(180)
        ->and($order->getMedia('images')->pluck('name')->sort()->values()->all())->toBe(['by-hand', 'roma'])
        ->and(updatedEntries($order))->toBe(1);

    Notification::assertSentToTimes($this->factory, AppNotification::class, 1);
});

test('two models\' pieces of the same name are told apart', function () {
    $milano = modelWithPieces('Milano', ['Sofa' => 240]);
    $roma = modelWithPieces('Roma', ['Sofa' => 200]);
    $both = piecesLine($milano, ['Sofa' => 1]);
    $both['pieces'][] = piecesLine($roma, ['Sofa' => 2])['pieces'][0];
    [$preform, $order] = orderedLine($this, $both);

    saveLine($this, [...$both, 'pieces' => [$both['pieces'][1]]], $preform);

    expect($order->items()->get()->map->only('quantity', 'length_cm')->all())->toBe([['quantity' => 2, 'length_cm' => 200]]);
});

test('another layout rebuilds the rows, and the factory is told', function () {
    [$preform, $order] = orderedLine($this, deskLine(['category' => 'other']));

    saveLine($this, deskLine(['category' => 'bedrooms']), $preform);

    expect($order->refresh()->type)->toBe(ProductionOrderType::Bedroom)
        ->and(rowQuantities($order))->toBe(['Desk' => 2])
        ->and($order->updated_after_sending_at)->not->toBeNull();
});

test('a price change does nothing', function () {
    [$preform, $order] = orderedLine($this, deskLine());

    saveLine($this, deskLine(['unit_price' => '999']), $preform);

    expect($order->refresh()->updated_after_sending_at)->toBeNull()
        ->and($order->needsReview())->toBeFalse()
        ->and(updatedEntries($order))->toBe(0);
    Notification::assertNothingSent();
});

test('an arrived or delivered order is left alone and flagged', function (string $state) {
    [$preform, $order] = orderedLine($this, deskLine());
    $order->forceFill(['warehouse_state' => $state])->save();

    saveLine($this, deskLine(['color' => 'Green']), $preform);

    $order->refresh();

    expect($order->color)->toBe('Beige')
        ->and($order->needsReview())->toBeTrue()
        ->and($order->updated_after_sending_at)->toBeNull();
    Notification::assertNothingSent();

    $this->get(route('production-orders.show', $order))->assertInertia(fn ($page) => $page
        ->where('order.review.changes', [['kind' => 'color', 'old' => 'Beige', 'new' => 'Green']]));
})->with(['arrived', 'delivered', 'delivered_directly']);

test('a line with several live orders has them all flagged, none changed', function () {
    [$preform, $order] = orderedLine($this, deskLine());
    $second = ProductionOrder::factory()->create(['preform_id' => $preform->id, 'preform_line_id' => $order->preform_line_id]);

    saveLine($this, deskLine(['quantity' => 5]), $preform);

    expect(rowQuantities($order))->toBe(['Desk' => 2])
        ->and($order->fresh()->needsReview())->toBeTrue()
        ->and($second->fresh()->needsReview())->toBeTrue();
});

test('a draft is updated without a notification', function () {
    [$preform, $order] = orderedLine($this, deskLine(), sent: false);

    saveLine($this, deskLine(['quantity' => 4]), $preform);

    expect(rowQuantities($order))->toBe(['Desk' => 4])
        ->and($order->refresh()->updated_after_sending_at)->toBeNull()
        ->and($order->needsReview())->toBeFalse();
    Notification::assertNothingSent();
});

test('an automatic update clears an earlier flag', function () {
    [$preform, $order] = orderedLine($this, deskLine());
    $order->forceFill(['review_flagged_at' => now(), 'review_baseline' => ['quantity' => 1, 'sale_unit' => null, 'pieces' => [], 'photos' => []]])->save();

    saveLine($this, deskLine(['quantity' => 3]), $preform);

    expect($order->fresh()->needsReview())->toBeFalse();
});

test('a changed quantity of a row renamed on the order is flagged, not guessed', function () {
    [$preform, $order] = orderedLine($this, deskLine());
    $order->items()->sole()->update(['name' => 'Desk with drawers']);

    saveLine($this, deskLine(['quantity' => 3]), $preform);

    expect(rowQuantities($order))->toBe(['Desk with drawers' => 2])
        ->and($order->fresh()->needsReview())->toBeTrue();
});

/**
 * A sent order for one sofa and two corners, the corners split into one left
 * and one right on the order.
 *
 * @return array{0: Preform, 1: ProductionOrder, 2: FurnitureModel}
 */
function splitCorners(object $test): array
{
    $model = modelWithPieces('Milano', ['Sofa' => 240, 'Corner' => 100]);
    $model->update(['category' => 'living_rooms']);
    $model->pieces()->where('name', 'Corner')->sole()->update(['size_type' => 'corner']);
    [$preform, $order] = orderedLine($test, piecesLine($model, ['Sofa' => 1, 'Corner' => 2]));

    $order->items()->where('size_type', 'corner')->sole()->update(['quantity' => 1, 'side' => 'left']);
    $order->items()->create(['size_type' => 'corner', 'side' => 'right', 'quantity' => 1, 'position' => 9]);

    return [$preform, $order, $model];
}

/**
 * @return array<string, int>
 */
function cornerQuantities(ProductionOrder $order): array
{
    return $order->items()->where('size_type', 'corner')->get()
        ->mapWithKeys(fn ($item): array => [$item->side->value => $item->quantity])->all();
}

test('a row split on the order is left alone and flagged when its quantity changes', function () {
    [$preform, $order, $model] = splitCorners($this);

    saveLine($this, piecesLine($model, ['Sofa' => 1, 'Corner' => 3]), $preform);

    expect(cornerQuantities($order))->toBe(['left' => 1, 'right' => 1])
        ->and($order->fresh()->needsReview())->toBeTrue();

    // Back to what the split rows add up to: nothing to do, nothing to review.
    saveLine($this, piecesLine($model, ['Sofa' => 1, 'Corner' => 2]), $preform);

    expect(cornerQuantities($order))->toBe(['left' => 1, 'right' => 1])
        ->and($order->fresh()->needsReview())->toBeFalse();
});

test('a row split on the order is left alone and flagged when its piece is removed', function () {
    [$preform, $order, $model] = splitCorners($this);

    saveLine($this, piecesLine($model, ['Sofa' => 1]), $preform);

    expect(cornerQuantities($order))->toBe(['left' => 1, 'right' => 1])
        ->and($order->fresh()->needsReview())->toBeTrue();
});

test('a flag stays through other updates until the quantities match', function () {
    [$preform, $order, $model] = splitCorners($this);
    $line = fn (int $corners): array => [...piecesLine($model, ['Sofa' => 1, 'Corner' => $corners]), 'color' => 'Green'];

    saveLine($this, piecesLine($model, ['Sofa' => 1, 'Corner' => 3]), $preform);
    $baseline = $order->fresh()->review_baseline;
    saveLine($this, $line(3), $preform);

    $order->refresh();

    expect($order->color)->toBe('Green')
        ->and($order->needsReview())->toBeTrue()
        ->and($order->review_baseline)->toEqual($baseline);

    saveLine($this, $line(2), $preform);

    expect($order->fresh()->needsReview())->toBeFalse();
});

test('split rows are left alone and flagged when their name or model changes', function (string $change) {
    $before = $change === 'name' ? deskLine() : piecesLine(modelWithPieces('Milano', ['Bed' => 200]), ['Bed' => 2]);
    $after = $change === 'name' ? deskLine(['item_name' => 'Table']) : piecesLine(modelWithPieces('Roma', ['Bed' => 180]), ['Bed' => 2]);
    [$preform, $order] = orderedLine($this, $before);
    $row = $order->items()->sole();
    $row->update(['quantity' => 1]);
    $row->replicate()->fill(['position' => 1])->save();
    $rows = fn (): array => $order->items()->get()->map->only('id', 'name', 'quantity', 'length_cm')->all();
    $split = $rows();

    saveLine($this, $after, $preform);

    expect($rows())->toBe($split)
        ->and($order->fresh()->needsReview())->toBeTrue();
})->with(['name', 'model']);
