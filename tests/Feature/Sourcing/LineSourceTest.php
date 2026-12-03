<?php

use App\Enums\LineSource;
use App\Enums\RoleName;
use App\Models\Preform;
use App\Models\PreformLine;
use App\Models\ProductionOrder;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->travelTo('2026-11-10 09:00:00');
    $this->seller = User::factory()->withRole(RoleName::Sales)->create();
    $this->preform = Preform::factory()->create(['seller_id' => $this->seller->id]);
});

/**
 * @param  array<string, mixed>  $attributes
 */
function sourcedLine(Preform $preform, string $name, array $attributes = []): PreformLine
{
    return $preform->lines()->create([
        'item_name' => $name,
        'category' => 'other',
        'quantity' => 1,
        'unit_price' => '500',
        'line_total' => '500',
        ...$attributes,
    ]);
}

/**
 * The preform form's payload with "other" items.
 *
 * @param  list<array<string, mixed>>  $lines
 * @return array<string, mixed>
 */
function sourcePayload(Preform $preform, array $lines): array
{
    return [
        'customer_id' => $preform->customer_id,
        'seller_id' => $preform->seller_id,
        'order_date' => '2026-11-01',
        'delivery_date' => '2026-12-01',
        'lines' => array_map(fn (array $line): array => [
            'type' => 'custom',
            'item_name' => 'TV unit',
            'category' => 'other',
            'quantity' => 1,
            'unit_price' => '300',
            ...$line,
        ], $lines),
    ];
}

describe('made by', function () {
    test('a line saved without a source is made by the factory', function () {
        $this->actingAs($this->seller)
            ->post(route('preforms.store'), sourcePayload($this->preform, [[]]))
            ->assertSessionHasNoErrors();

        expect(PreformLine::query()->sole()->source)->toBe(LineSource::Factory)
            // A row written without the column (every existing line) too.
            ->and(sourcedLine($this->preform, 'Old line')->fresh()->source)->toBe(LineSource::Factory);
    });

    test('sales sets it, an edit that omits it keeps it, and a change is logged', function () {
        $line = sourcedLine($this->preform, 'TV unit', ['source' => 'supplier']);

        $this->actingAs($this->seller)
            ->put(route('preforms.update', $this->preform), sourcePayload($this->preform, [['id' => $line->id]]))
            ->assertSessionHasNoErrors();

        expect($line->fresh()->source)->toBe(LineSource::Supplier);

        $this->actingAs($this->seller)
            ->put(route('preforms.update', $this->preform), sourcePayload($this->preform, [['id' => $line->id, 'source' => 'mixed']]))
            ->assertSessionHasNoErrors();

        expect($line->fresh()->source)->toBe(LineSource::Mixed);

        $changes = Activity::query()->where('subject_type', $this->preform->getMorphClass())->where('event', 'updated')->get()
            ->pluck('attribute_changes')->toJson();

        expect($changes)->toContain('"source":"mixed"');
    });

    test('an unknown source is refused', function () {
        $this->actingAs($this->seller)
            ->post(route('preforms.store'), sourcePayload($this->preform, [['source' => 'warehouse']]))
            ->assertSessionHasErrors('lines.0.source');
    });
});

describe('production orders', function () {
    test('supplier lines get none; factory and mixed lines do', function () {
        $factory = sourcedLine($this->preform, 'Bed', ['source' => 'factory']);
        $supplier = sourcedLine($this->preform, 'Marble top', ['source' => 'supplier']);
        $mixed = sourcedLine($this->preform, 'Table', ['source' => 'mixed']);

        $this->actingAs($this->seller)
            ->post(route('production-orders.generate', $this->preform))
            ->assertSessionHasNoErrors();

        expect(ProductionOrder::query()->pluck('preform_line_id')->sort()->values()->all())
            ->toBe([$factory->id, $mixed->id])
            ->and($supplier->productionOrders()->exists())->toBeFalse();
    });

    test('changing the source later deletes and cancels nothing, and shows where the line still is', function () {
        $line = sourcedLine($this->preform, 'TV unit');
        $this->actingAs($this->seller)->post(route('production-orders.generate', $this->preform));

        $this->actingAs($this->seller)
            ->put(route('preforms.update', $this->preform), sourcePayload($this->preform, [['id' => $line->id, 'source' => 'supplier']]))
            ->assertSessionHasNoErrors();

        $order = ProductionOrder::query()->sole();

        expect($order->cancelled_at)->toBeNull()
            ->and($order->deleted_at)->toBeNull();

        $this->actingAs($this->seller)
            ->get(route('preforms.show', $this->preform))
            ->assertInertia(fn (Assert $page) => $page
                ->where('preform.lines.0.source', 'supplier')
                ->where('preform.lines.0.destinations.0.kind', 'factory')
                ->where('preform.lines.0.destinations.0.order_id', $order->id)
                ->where('preform.lines.0.destinations.1.kind', 'supplier')
                ->where('preform.lines.0.destinations.1.state', 'missing'));
    });

    test('a draft order of a mixed line reminds the showroom, until it is sent', function () {
        sourcedLine($this->preform, 'Table', ['source' => 'mixed']);
        $this->actingAs($this->seller)->post(route('production-orders.generate', $this->preform));
        $order = ProductionOrder::query()->sole();

        $this->actingAs($this->seller)
            ->get(route('production-orders.show', $order))
            ->assertInertia(fn (Assert $page) => $page->where('order.mixed_line_reminder', true));

        $this->actingAs($this->seller)
            ->get(route('preforms.show', $this->preform))
            ->assertInertia(fn (Assert $page) => $page->loadDeferredProps(fn (Assert $reload) => $reload
                ->where('production_orders.0.mixed_line_reminder', true)));

        $this->actingAs($this->seller)->post(route('production-orders.send', $order))->assertSessionHasNoErrors();

        $this->actingAs($this->seller)
            ->get(route('production-orders.show', $order))
            ->assertInertia(fn (Assert $page) => $page->where('order.mixed_line_reminder', false));
    });

    test('a factory line has no reminder', function () {
        sourcedLine($this->preform, 'Bed');
        $this->actingAs($this->seller)->post(route('production-orders.generate', $this->preform));

        $this->actingAs($this->seller)
            ->get(route('production-orders.show', ProductionOrder::query()->sole()))
            ->assertInertia(fn (Assert $page) => $page->where('order.mixed_line_reminder', false));
    });
});
