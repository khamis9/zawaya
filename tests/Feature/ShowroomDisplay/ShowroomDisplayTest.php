<?php

use App\Enums\DisplayStatus;
use App\Enums\ProductCategory;
use App\Enums\RoleName;
use App\Enums\SaleUnit;
use App\Models\FurnitureModel;
use App\Models\FurnitureModelPiece;
use App\Models\ShowroomDisplayItem;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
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
    test('marks an item sold on a date and logs it', function () {
        $item = ShowroomDisplayItem::factory()->create();

        $this->actingAs(User::factory()->withRole(RoleName::Sales)->create())
            ->put(route('showroom-display.status', $item), ['status' => 'sold', 'date' => '2026-11-05'])
            ->assertSessionHasNoErrors();

        $item->refresh();
        $entry = Activity::query()->where('subject_id', $item->id)->where('log_name', 'showroom_display')->where('event', 'updated')->sole();

        expect($item->status)->toBe(DisplayStatus::Sold)
            ->and($item->status_changed_on?->toDateString())->toBe('2026-11-05')
            ->and($entry->attribute_changes->toArray())->toBe([
                'attributes' => ['status' => 'sold', 'status_changed_on' => '2026-11-05'],
                'old' => ['status' => 'on_display', 'status_changed_on' => null],
            ]);
    });

    test('marks an item removed', function () {
        $item = ShowroomDisplayItem::factory()->create();

        $this->actingAs(User::factory()->withRole(RoleName::Sales)->create())
            ->put(route('showroom-display.status', $item), ['status' => 'removed', 'date' => '2026-11-06']);

        expect($item->fresh()->status)->toBe(DisplayStatus::Removed);
    });

    test('putting an item back on display starts a new display date', function () {
        $item = ShowroomDisplayItem::factory()->removed()->create();

        $this->actingAs(User::factory()->withRole(RoleName::Sales)->create())
            ->put(route('showroom-display.status', $item), ['status' => 'on_display', 'date' => '2026-11-07']);

        $item->refresh();

        expect($item->status)->toBe(DisplayStatus::OnDisplay)
            ->and($item->status_changed_on)->toBeNull()
            ->and($item->displayed_on->toDateString())->toBe('2026-11-07');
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
        $sofa = FurnitureModel::factory()->create(['category' => ProductCategory::LivingRooms]);
        $bed = FurnitureModel::factory()->create(['category' => ProductCategory::Bedrooms]);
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
