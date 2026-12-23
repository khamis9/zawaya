<?php

use App\Enums\RoleName;
use App\Models\FurnitureModel;
use App\Models\StockItem;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Inertia\Testing\AssertableInertia as Assert;

test('the factory opens the catalog but never sees a price in it', function () {
    $this->seed(RolesAndPermissionsSeeder::class);

    $factory = User::factory()->withRole(RoleName::Factory)->create();
    $model = FurnitureModel::factory()->withPieces(['Bed'])->create([
        'name' => 'Marble corner',
        'set_retail_price' => '1500.00',
        'set_wholesale_price' => '1200.00',
        'set_cost_price' => '900.00',
    ]);
    $model->pieces()->update(['retail_price' => '701.00', 'wholesale_price' => '601.00', 'cost_price' => '401.00']);
    $stock = StockItem::factory()->create(['sale_price' => '777.00', 'cost_price' => '333.00']);

    activity('furniture_models')->performedOn($model)->event('updated')
        ->withChanges(['attributes' => ['set_retail_price' => '1600.00'], 'old' => ['set_retail_price' => '1500.00']])
        ->log('updated');

    $props = function ($response): string {
        $json = '';
        $response->assertOk()->assertInertia(function (Assert $page) use (&$json): void {
            $json = json_encode($page->toArray()['props']);
        });

        return $json;
    };

    $forbidden = ['retail_price', 'wholesale_price', 'cost_price', 'sale_price', 'sale_value', '1500.00', '1200.00', '900.00', '701.00', '601.00', '401.00', '1600.00', '777.00', '333.00'];

    $pages = [
        'list' => $props($this->actingAs($factory)->get(route('models.index'))),
        'list sorted by price' => $props($this->actingAs($factory)->get(route('models.index', ['sort' => 'price']))),
        'model page' => $props($this->actingAs($factory)->get(route('models.show', $model))),
        'stock page' => $props($this->actingAs($factory)->get(route('warehouse.stock.show', $stock))),
        'stock list' => $props($this->actingAs($factory)->get(route('warehouse.stock.index'))),
    ];

    $pages['model activity'] = '';
    $this->actingAs($factory)->get(route('models.show', $model))->assertInertia(function (Assert $page) use (&$pages): void {
        $page->loadDeferredProps(function (Assert $reload) use (&$pages): void {
            $pages['model activity'] = json_encode($reload->toArray()['props']['activity'] ?? []);
        });
    });

    $pages['model search'] = $this->actingAs($factory)->getJson(route('models.search', ['q' => 'Marble']))->assertOk()->getContent();
    $pages['global search'] = $this->actingAs($factory)->getJson(route('search', ['q' => 'Marble']))->assertOk()->getContent();

    foreach ($pages as $name => $json) {
        foreach ($forbidden as $needle) {
            expect($json)->not->toContain($needle, "{$name} shows {$needle}");
        }
    }

    expect($pages['model search'])->toContain('Marble corner')
        ->and($pages['global search'])->toContain('Marble corner');

    $this->actingAs($factory)->get(route('models.index', ['sort' => 'price']))
        ->assertInertia(fn (Assert $page) => $page->where('table.sort', 'name'));
});
