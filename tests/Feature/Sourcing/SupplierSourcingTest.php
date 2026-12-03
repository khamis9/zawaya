<?php

use App\Actions\SupplierOrders\ChangeSupplierOrderStatus;
use App\Actions\SupplierOrders\SaveSupplierOrder;
use App\Enums\RoleName;
use App\Models\Preform;
use App\Models\PreformLine;
use App\Models\Supplier;
use App\Models\SupplierOrder;
use App\Models\SupplierOrderLine;
use App\Models\User;
use App\Support\SupplierBalances;
use App\Support\SupplierLedger;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    Storage::fake('public');
    $this->travelTo('2026-11-10 09:00:00');
    $this->accounting = User::factory()->withRole(RoleName::Accounting)->create();
    $this->supplier = Supplier::factory()->create();
    $this->preform = Preform::factory()->create();
    $this->line = $this->preform->lines()->create([
        'item_name' => 'Corner sofa',
        'category' => 'living_rooms',
        'source' => 'supplier',
        'color' => 'Olive',
        'notes' => 'Oak legs, 12 cm',
        'remarks' => 'INTERNAL margin is tight',
        'quantity' => 3,
        'unit_price' => '500',
        'line_total' => '1500',
    ]);
});

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function sourcingPayload(Supplier $supplier, ?Preform $preform, array $line = [], array $overrides = []): array
{
    return [
        'supplier_id' => $supplier->id,
        'customer_id' => null,
        'preform_id' => $preform?->id,
        'ordered_on' => '2026-11-09',
        'expected_on' => '2026-11-20',
        'voucher_number' => null,
        'notes' => null,
        'lines' => [['id' => null, 'description' => 'Corner sofa', 'quantity' => 1, 'unit_price' => '100.00', ...$line]],
        ...$overrides,
    ];
}

/**
 * An order placed through the form, linked to the preform line.
 *
 * @param  array<string, mixed>  $line
 */
function placeLinked(object $test, array $line = [], ?Supplier $supplier = null): SupplierOrder
{
    $test->actingAs($test->accounting)
        ->post(route('supplier-orders.store'), sourcingPayload($supplier ?? $test->supplier, $test->preform, ['preform_line_id' => $test->line->id, ...$line]))
        ->assertSessionHasNoErrors();

    return SupplierOrder::query()->latest('id')->firstOrFail();
}

function addPhoto(PreformLine $line, string $name): void
{
    $line->addMedia(UploadedFile::fake()->image($name.'.jpg'))->usingName($name)->toMediaCollection('images');
}

/**
 * @return list<string>
 */
function orderPhotos(SupplierOrder $order): array
{
    /** @var SupplierOrderLine $line */
    $line = $order->lines()->firstOrFail();

    return $line->getMedia('images')->pluck('name')->sort()->values()->all();
}

describe('from the preform', function () {
    test('the prefill offers the line\'s details, colour and quantity, never its internal notes', function () {
        $this->actingAs($this->accounting)
            ->get(route('preforms.show', $this->preform))
            ->assertInertia(fn (Assert $page) => $page->loadDeferredProps(fn (Assert $reload) => $reload
                ->where('supplier_prefill.0.preform_line_id', $this->line->id)
                ->where('supplier_prefill.0.name', 'Corner sofa')
                ->where('supplier_prefill.0.quantity', 3)
                ->where('supplier_prefill.0.ordered', false)
                ->where('supplier_prefill.0.details', fn (string $details) => str_contains($details, 'Oak legs, 12 cm')
                    && str_contains($details, 'Olive')
                    && ! str_contains($details, 'INTERNAL'))));

        $response = $this->actingAs($this->accounting)->getJson(route('supplier-orders.preform-lines', $this->preform))->assertOk();

        expect($response->getContent())->not->toContain('INTERNAL');
    });

    test('sales is offered nothing and cannot place the order', function () {
        $sales = User::factory()->withRole(RoleName::Sales)->create();

        $this->actingAs($sales)
            ->get(route('preforms.show', $this->preform))
            ->assertInertia(fn (Assert $page) => $page->loadDeferredProps(fn (Assert $reload) => $reload->where('supplier_prefill', [])));

        $this->actingAs($sales)
            ->post(route('supplier-orders.store'), sourcingPayload($this->supplier, $this->preform, ['preform_line_id' => $this->line->id]))
            ->assertForbidden();
    });

    test('one preform line can be split across two supplier orders', function () {
        $first = placeLinked($this, ['quantity' => 2]);
        $second = placeLinked($this, ['quantity' => 1], Supplier::factory()->create());

        expect($this->line->supplierOrderLines()->pluck('supplier_order_id')->sort()->values()->all())
            ->toBe([$first->id, $second->id]);
    });

    test('a line of another preform is refused', function () {
        $other = Preform::factory()->create()->lines()->create(['item_name' => 'Bed', 'quantity' => 1, 'unit_price' => '1', 'line_total' => '1']);

        $this->actingAs($this->accounting)
            ->post(route('supplier-orders.store'), sourcingPayload($this->supplier, $this->preform, ['preform_line_id' => $other->id]))
            ->assertSessionHasErrors('lines.0.preform_line_id');

        expect(SupplierOrder::query()->count())->toBe(0);
    });
});

describe('photos', function () {
    test('the preform line\'s photos are copied, next to uploads of the order\'s own', function () {
        addPhoto($this->line, 'fabric');

        $order = placeLinked($this, ['images' => [UploadedFile::fake()->image('sketch.jpg')]]);

        expect(orderPhotos($order))->toBe(['fabric', 'sketch']);
    });

    test('a later change on the preform line reaches orders not sent yet, never sent ones', function () {
        addPhoto($this->line, 'fabric');
        $unsent = placeLinked($this);
        $sent = placeLinked($this, [], Supplier::factory()->create());
        ChangeSupplierOrderStatus::markSent($sent, $this->accounting);

        $this->actingAs(User::factory()->withRole(RoleName::Sales)->create())
            ->put(route('preforms.update', $this->preform), [
                'customer_id' => $this->preform->customer_id,
                'seller_id' => User::factory()->withRole(RoleName::Sales)->create()->id,
                'order_date' => '2026-11-01',
                'delivery_date' => '2026-12-01',
                'lines' => [[
                    'id' => $this->line->id,
                    'type' => 'custom',
                    'item_name' => 'Corner sofa',
                    'category' => 'living_rooms',
                    'quantity' => 3,
                    'unit_price' => '500',
                    'images' => [UploadedFile::fake()->image('measurements.jpg')],
                ]],
            ])
            ->assertSessionHasNoErrors();

        expect(orderPhotos($unsent))->toBe(['fabric', 'measurements'])
            ->and(orderPhotos($sent))->toBe(['fabric']);
    });
});

describe('buy price', function () {
    test('it is optional: an unpriced line counts nothing until priced', function () {
        $order = placeLinked($this, ['quantity' => 2, 'unit_price' => null]);

        expect($order->total)->toBe('0.00')
            ->and($order->lines()->sole()->unit_price)->toBeNull();

        $this->actingAs($this->accounting)
            ->put(route('supplier-orders.update', $order), sourcingPayload($this->supplier, $this->preform, [
                'id' => $order->lines()->sole()->id,
                'quantity' => 2,
                'unit_price' => '75',
            ]))
            ->assertSessionHasNoErrors();

        expect($order->fresh()->total)->toBe('150.00')
            ->and(SupplierBalances::balanceCents($this->supplier))->toBe(15000);
    });

    test('sending and undoing it leave the balance as it was', function () {
        $order = placeLinked($this);
        $balances = fn (): array => [SupplierBalances::balanceCents($this->supplier), SupplierLedger::for($this->supplier->fresh())['summary']];
        $before = $balances();

        ChangeSupplierOrderStatus::markSent($order, $this->accounting);
        expect($balances())->toEqual($before);

        ChangeSupplierOrderStatus::undoSent($order);
        expect($balances())->toEqual($before)
            ->and($before[0])->toBe(10000);
    });
});

describe('sent to the supplier', function () {
    test('confirming stamps who and when, once, and it can be undone', function () {
        $order = placeLinked($this);

        $this->actingAs($this->accounting)->post(route('supplier-orders.sent', $order))->assertSessionHasNoErrors();
        $this->travel(1)->hours();
        $this->actingAs($this->accounting)->post(route('supplier-orders.sent', $order))->assertSessionHasNoErrors();

        expect($order->fresh())
            ->sent_by->toBe($this->accounting->id)
            ->sent_at->format('Y-m-d H:i')->toBe('2026-11-10 09:00')
            ->and(Activity::query()->where('event', 'sent_to_supplier')->count())->toBe(1);

        $this->actingAs($this->accounting)->delete(route('supplier-orders.sent.undo', $order))->assertSessionHasNoErrors();

        expect($order->fresh())
            ->sent_at->toBeNull()
            ->sent_by->toBeNull()
            ->and(Activity::query()->where('event', 'sending_undone')->count())->toBe(1);
    });

    test('a cancelled order cannot be marked as sent', function () {
        $order = placeLinked($this);
        ChangeSupplierOrderStatus::cancel($order, 'No stock', $this->accounting);

        $this->actingAs($this->accounting)
            ->post(route('supplier-orders.sent', $order))
            ->assertSessionHasErrors('status');

        expect($order->fresh()->sent_at)->toBeNull();
    });

    test('sales cannot mark it', function () {
        $order = placeLinked($this);

        $this->actingAs(User::factory()->withRole(RoleName::Sales)->create())
            ->post(route('supplier-orders.sent', $order))
            ->assertForbidden();
    });

    test('a change to what the supplier received flags it until it is sent again; a price does not', function () {
        $order = placeLinked($this);
        ChangeSupplierOrderStatus::markSent($order, $this->accounting);
        $lineId = $order->lines()->sole()->id;
        $update = fn (array $line) => $this->actingAs($this->accounting)
            ->put(route('supplier-orders.update', $order), sourcingPayload($this->supplier, $this->preform, ['id' => $lineId, ...$line]))
            ->assertSessionHasNoErrors();

        $update(['unit_price' => '120.00']);
        expect($order->fresh()->updated_after_sending_at)->toBeNull();

        $update(['unit_price' => '120.00', 'quantity' => 2]);
        expect($order->fresh()->updated_after_sending_at)->not->toBeNull();

        ChangeSupplierOrderStatus::markSent($order->fresh(), $this->accounting);
        expect($order->fresh()->updated_after_sending_at)->toBeNull();
    });

    test('moving a sent order to another supplier makes it not sent', function () {
        $order = placeLinked($this);
        ChangeSupplierOrderStatus::markSent($order, $this->accounting);

        SaveSupplierOrder::handle($order, [
            'supplier_id' => Supplier::factory()->create()->id,
            'customer_id' => null,
            'preform_id' => $this->preform->id,
            'ordered_on' => '2026-11-09',
            'expected_on' => '2026-11-20',
            'voucher_number' => null,
            'notes' => null,
        ], [['id' => $order->lines()->sole()->id, 'description' => 'Corner sofa', 'quantity' => 1, 'unit_price' => '100.00']], $this->accounting);

        expect($order->fresh()->sent_at)->toBeNull();
    });

    test('the list filters by sent and not sent', function () {
        $sent = placeLinked($this);
        $waiting = placeLinked($this, [], Supplier::factory()->create());
        ChangeSupplierOrderStatus::markSent($sent, $this->accounting);

        foreach (['sent' => $sent, 'not_sent' => $waiting] as $filter => $expected) {
            $this->actingAs($this->accounting)
                ->get(route('supplier-orders.index', ['filter' => ['sent' => $filter]]))
                ->assertInertia(fn (Assert $page) => $page->has('orders.data', 1)->where('orders.data.0.id', $expected->id));
        }
    });
});
