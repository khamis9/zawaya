<?php

use App\Actions\Profits\UpdateLineCost;
use App\Enums\CostSource;
use App\Enums\RoleName;
use App\Models\Customer;
use App\Models\FurnitureModel;
use App\Models\FurnitureModelPiece;
use App\Models\Preform;
use App\Models\PreformLine;
use App\Models\User;
use App\Support\CatalogLineCost;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->sales = User::factory()->withRole(RoleName::Sales)->create();
    $this->admin = User::factory()->withRole(RoleName::Admin)->create();
    $this->customer = Customer::factory()->retail()->create();
    $this->model = FurnitureModel::factory()->create(['set_retail_price' => '1000.00', 'set_cost_price' => '600.00']);
});

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function costedLine(FurnitureModel $model, array $overrides = []): array
{
    return ['type' => 'catalog', 'furniture_model_id' => $model->id, 'sale_unit' => 'set', 'quantity' => 1, ...$overrides];
}

/**
 * Create (or with a preform, update) a preform through the form, as sales.
 *
 * @param  list<array<string, mixed>>  $lines
 */
function saveAsSales(object $test, array $lines, ?Preform $preform = null): Preform
{
    $payload = [
        'customer_id' => $test->customer->id,
        'seller_id' => $test->sales->id,
        'order_date' => '2026-11-01',
        'delivery_date' => '2026-12-01',
        'notes' => null,
        'lines' => $lines,
    ];

    $test->actingAs($test->sales);

    /** @var TestResponse $response */
    $response = $preform === null
        ? $test->post(route('preforms.store'), $payload)
        : $test->put(route('preforms.update', $preform), $payload);

    $response->assertSessionHasNoErrors();

    return $preform?->refresh() ?? Preform::query()->latest('id')->firstOrFail();
}

function onlyLine(Preform $preform): PreformLine
{
    return $preform->lines()->sole();
}

describe('from the catalog', function () {
    test('a saved line keeps the catalog cost of the day, times its quantity', function () {
        $preform = saveAsSales($this, [costedLine($this->model, ['quantity' => 2])]);
        $this->model->update(['set_cost_price' => '700.00']);

        saveAsSales($this, [costedLine($this->model, ['quantity' => 2, 'id' => onlyLine($preform)->id, 'color' => 'Beige'])], $preform);

        expect(onlyLine($preform)->cost_total)->toBe('1200.00')
            ->and(onlyLine($preform)->cost_source)->toBe(CostSource::Catalog);
    });

    test('changing the quantity or the model takes the catalog cost again', function () {
        $preform = saveAsSales($this, [costedLine($this->model)]);
        $this->model->update(['set_cost_price' => '700.00']);

        saveAsSales($this, [costedLine($this->model, ['quantity' => 3, 'id' => onlyLine($preform)->id])], $preform);

        expect(onlyLine($preform)->cost_total)->toBe('2100.00');

        $other = FurnitureModel::factory()->create(['set_cost_price' => '450.00']);
        saveAsSales($this, [costedLine($other, ['id' => onlyLine($preform)->id])], $preform);

        expect(onlyLine($preform)->cost_total)->toBe('450.00');
    });

    test('pieces cost their quantities, and a piece without a cost leaves the line incomplete', function () {
        $sofa = FurnitureModelPiece::factory()->for($this->model)->create(['cost_price' => '200.00']);
        $pouf = FurnitureModelPiece::factory()->for($this->model)->create(['cost_price' => null]);
        $pieces = fn (array $rows): array => costedLine($this->model, ['sale_unit' => 'pieces', 'pieces' => $rows]);

        $preform = saveAsSales($this, [$pieces([['piece_id' => $sofa->id, 'quantity' => 2], ['piece_id' => $pouf->id, 'quantity' => 1]])]);

        expect(onlyLine($preform)->cost_total)->toBe('400.00')
            ->and(onlyLine($preform)->cost_incomplete)->toBeTrue();
    });

    test('a set without a set cost costs the sum of its pieces', function () {
        $this->model->update(['set_cost_price' => null]);
        FurnitureModelPiece::factory()->for($this->model)->create(['cost_price' => '200.00']);
        FurnitureModelPiece::factory()->for($this->model)->create(['cost_price' => '50.50']);

        $preform = saveAsSales($this, [costedLine($this->model, ['quantity' => 2])]);

        expect(onlyLine($preform)->cost_total)->toBe('501.00')
            ->and(onlyLine($preform)->cost_incomplete)->toBeFalse();
    });

    test('custom, supplier and mixed lines get no cost of their own', function (array $line) {
        $preform = saveAsSales($this, [$line['type'] === 'custom' ? $line : costedLine($this->model, $line)]);

        expect(onlyLine($preform)->cost_total)->toBeNull()
            ->and(onlyLine($preform)->cost_source)->toBeNull();
    })->with([
        'custom' => [['type' => 'custom', 'item_name' => 'TV unit', 'quantity' => 1, 'unit_price' => '500']],
        'supplier' => [['type' => 'catalog', 'source' => 'supplier']],
        'mixed' => [['type' => 'catalog', 'source' => 'mixed']],
    ]);

    test('switching a line to mixed clears the cost the catalog gave it', function () {
        $preform = saveAsSales($this, [costedLine($this->model)]);

        saveAsSales($this, [costedLine($this->model, ['source' => 'mixed', 'id' => onlyLine($preform)->id])], $preform);

        expect(onlyLine($preform)->cost_total)->toBeNull()
            ->and(onlyLine($preform)->cost_source)->toBeNull();

        saveAsSales($this, [costedLine($this->model, ['source' => 'factory', 'id' => onlyLine($preform)->id])], $preform);

        expect(onlyLine($preform)->cost_total)->toBe('600.00');
    });
});

describe('typed by hand', function () {
    test('it survives later saves and is flagged once the line changes', function (array $change) {
        $preform = saveAsSales($this, [costedLine($this->model)]);
        UpdateLineCost::handle($preform, onlyLine($preform), '650', $this->admin);

        saveAsSales($this, [costedLine($this->model, ['id' => onlyLine($preform)->id, 'color' => 'Beige'])], $preform);

        expect(onlyLine($preform)->costIsStale())->toBeFalse();

        saveAsSales($this, [costedLine($this->model, ['id' => onlyLine($preform)->id, ...$change])], $preform);

        expect(onlyLine($preform)->cost_total)->toBe('650.00')
            ->and(onlyLine($preform)->cost_source)->toBe(CostSource::Manual)
            ->and(onlyLine($preform)->costIsStale())->toBeTrue();
    })->with([
        'quantity' => [['quantity' => 2]],
        'switched to mixed' => [['source' => 'mixed']],
    ]);

    test('going back to the catalog cost takes today\'s', function () {
        $preform = saveAsSales($this, [costedLine($this->model)]);
        UpdateLineCost::handle($preform, onlyLine($preform), '650', $this->admin);
        $this->model->update(['set_cost_price' => '700.00']);

        $this->actingAs($this->admin)
            ->put(route('profits.lines.cost', [$preform, onlyLine($preform)]), ['reset' => true])
            ->assertSessionHasNoErrors();

        expect(onlyLine($preform)->cost_total)->toBe('700.00')
            ->and(onlyLine($preform)->cost_source)->toBe(CostSource::Catalog)
            ->and(onlyLine($preform)->cost_entered_by)->toBeNull();
    });

    test('a supplier line takes no cost of its own', function () {
        $preform = saveAsSales($this, [costedLine($this->model, ['source' => 'supplier'])]);

        $this->actingAs($this->admin)
            ->put(route('profits.lines.cost', [$preform, onlyLine($preform)]), ['cost' => '10'])
            ->assertSessionHasErrors('cost');
    });

    test('a bad amount is refused', function (string $cost) {
        $preform = saveAsSales($this, [costedLine($this->model)]);

        $this->actingAs($this->admin)
            ->put(route('profits.lines.cost', [$preform, onlyLine($preform)]), ['cost' => $cost])
            ->assertSessionHasErrors('cost');

        expect(onlyLine($preform)->cost_total)->toBe('600.00');
    })->with(['empty' => [''], 'negative' => ['-1'], 'three decimals' => ['1.005']]);

    test('a line of another preform is not found', function () {
        $preform = saveAsSales($this, [costedLine($this->model)]);
        $other = saveAsSales($this, [costedLine($this->model)]);

        $this->actingAs($this->admin)
            ->put(route('profits.lines.cost', [$preform, onlyLine($other)]), ['cost' => '1'])
            ->assertNotFound();
    });

    test('changing a cost needs both permissions', function () {
        $preform = saveAsSales($this, [costedLine($this->model)]);
        $accounting = User::factory()->withRole(RoleName::Accounting)->create();
        $change = fn () => $this->actingAs($accounting->fresh())
            ->put(route('profits.lines.cost', [$preform, onlyLine($preform)]), ['cost' => '1']);

        $change()->assertForbidden();

        $accounting->givePermissionTo('profits.view');
        $change()->assertForbidden();

        $accounting->givePermissionTo('models.view_cost');
        $change()->assertSessionHasNoErrors();

        expect(onlyLine($preform)->cost_total)->toBe('1.00');
    });
});

describe('never seen without profits', function () {
    test('a sales save keeps the costs, and no preform page or activity carries them', function () {
        $preform = saveAsSales($this, [costedLine($this->model)]);
        UpdateLineCost::handle($preform, onlyLine($preform), '650', $this->admin);

        saveAsSales($this, [costedLine($this->model, ['id' => onlyLine($preform)->id, 'cost_total' => '1', 'quantity' => 2])], $preform);

        expect(onlyLine($preform)->cost_total)->toBe('650.00');

        foreach ([route('preforms.show', $preform), route('preforms.edit', $preform)] as $url) {
            foreach ([$this->sales, $this->admin] as $user) {
                $this->actingAs($user)->get($url)->assertOk()->assertInertia(fn (Assert $page) => $page
                    ->where('preform', fn ($props): bool => ! str_contains((string) json_encode($props), 'cost')));
            }
        }

        // The cost change is on the profit page's history only.
        $this->actingAs($this->admin)->get(route('preforms.show', $preform))
            ->assertInertia(fn (Assert $page) => $page->loadDeferredProps(fn (Assert $reload) => $reload
                ->where('activity', fn ($entries): bool => collect($entries)->doesntContain('event', 'line_cost_updated'))));

        $this->actingAs($this->admin)->get(route('profits.show', $preform))
            ->assertInertia(fn (Assert $page) => $page->loadDeferredProps(fn (Assert $reload) => $reload
                ->has('activity', 1)
                ->where('activity.0.changes.0.field', 'line_cost')
                ->where('activity.0.changes.0.old', '600.00')
                ->where('activity.0.changes.0.new', '650.00')));
    });

    test('a cost change on a user\'s activity is hidden from viewers without profits', function () {
        $preform = saveAsSales($this, [costedLine($this->model)]);
        UpdateLineCost::handle($preform, onlyLine($preform), '650', $this->admin);
        $entry = Activity::query()->where('log_name', 'profits')->sole();
        $viewer = User::factory()->withRole(RoleName::Sales)->create();
        $viewer->givePermissionTo('users.view');

        $this->actingAs($viewer)->get(route('admin.users.show', $this->admin))
            ->assertInertia(fn (Assert $page) => $page->loadDeferredProps(fn (Assert $reload) => $reload
                ->where('activity', fn ($entries): bool => collect($entries)->doesntContain('id', $entry->id))));
    });
});

test('lines older than costs are estimated from the catalog, factory ones only', function () {
    $preform = Preform::factory()->create();
    $line = fn (string $source): PreformLine => $preform->lines()->create([
        'furniture_model_id' => $this->model->id,
        'item_name' => $this->model->name,
        'sale_unit' => 'set',
        'source' => $source,
        'quantity' => 2,
        'unit_price' => '1000',
        'line_total' => '2000',
    ]);
    $factory = $line('factory');
    $mixed = $line('mixed');

    CatalogLineCost::backfill();

    expect($factory->refresh()->cost_total)->toBe('1200.00')
        ->and($factory->cost_source)->toBe(CostSource::Estimated)
        ->and($mixed->refresh()->cost_total)->toBeNull()
        ->and($mixed->cost_source)->toBeNull();
});
