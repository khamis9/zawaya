<?php

use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Models\Customer;
use App\Models\FurnitureModel;
use App\Models\Preform;
use App\Models\ShowroomDisplayItem;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->model = FurnitureModel::factory()->withPieces(['Bed'])->create([
        'name' => 'Milano',
        'set_retail_price' => '4321.00',
        'set_wholesale_price' => '3210.00',
    ]);
    $this->model->pieces()->update(['retail_price' => '987.00', 'wholesale_price' => '876.00']);
});

/**
 * A sales user after the matrix took "view models" away.
 */
function writerWithoutPrices(): User
{
    Role::findByName(RoleName::Sales->value)->revokePermissionTo(PermissionName::ModelsView->value);

    return User::factory()->withRole(RoleName::Sales)->create();
}

/**
 * @param  array<string, mixed>  $line
 * @return array<string, mixed>
 */
function catalogPayload(User $seller, FurnitureModel $model, array $line = []): array
{
    return [
        'customer_id' => Customer::factory()->create()->id,
        'seller_id' => $seller->id,
        'order_date' => '2026-11-01',
        'delivery_date' => '2026-12-01',
        'lines' => [['type' => 'catalog', 'furniture_model_id' => $model->id, 'sale_unit' => 'set', 'quantity' => 1, ...$line]],
    ];
}

test('the model picker sends no price to someone without models.view', function () {
    $response = $this->actingAs(writerWithoutPrices())
        ->getJson(route('models.search', ['q' => 'Milano']))
        ->assertOk()
        ->assertJsonPath('0.name', 'Milano')
        // Still enough to build a line: how it sells, and its pieces.
        ->assertJsonPath('0.sells_set', true)
        ->assertJsonPath('0.pieces.0.name', 'Bed');

    foreach (['set_retail_price', 'set_wholesale_price', 'price', 'wholesale_price'] as $key) {
        expect($response->json('0'))->not->toHaveKey($key);
    }

    expect($response->json('0.pieces.0'))->not->toHaveKey('retail_price')->not->toHaveKey('wholesale_price')
        ->and($response->getContent())->not->toContain('4321')->not->toContain('3210')->not->toContain('987')->not->toContain('876');
});

test('the model picker sends the prices to someone with models.view', function () {
    $this->actingAs(User::factory()->withRole(RoleName::Sales)->create())
        ->getJson(route('models.search', ['q' => 'Milano']))
        ->assertJsonPath('0.set_retail_price', '4321.00')
        ->assertJsonPath('0.set_wholesale_price', '3210.00')
        ->assertJsonPath('0.price', '4321.00')
        ->assertJsonPath('0.pieces.0.retail_price', '987.00');
});

test('a blank price is not filled from the catalog for someone who may not see it', function (array $line, string $error) {
    $seller = writerWithoutPrices();
    $line['pieces'] = isset($line['sale_unit']) ? [['piece_id' => $this->model->pieces()->sole()->id, 'quantity' => 1]] : [];

    $this->actingAs($seller)
        ->post(route('preforms.store'), catalogPayload($seller, $this->model, $line))
        ->assertSessionHasErrors($error);

    expect(Preform::query()->exists())->toBeFalse();
})->with([
    'a full set' => [[], 'lines.0.unit_price'],
    'by pieces' => [['sale_unit' => 'pieces'], 'lines.0.pieces'],
]);

test('they can type prices, and the saved ones are kept on a later edit', function () {
    $seller = writerWithoutPrices();
    $payload = catalogPayload($seller, $this->model, ['unit_price' => '1500']);

    $this->actingAs($seller)->post(route('preforms.store'), $payload)->assertSessionHasNoErrors();

    $preform = Preform::query()->sole();
    unset($payload['lines'][0]['unit_price']);
    $payload['lines'][0]['id'] = $preform->lines()->sole()->id;

    $this->actingAs($seller)->put(route('preforms.update', $preform), $payload)->assertSessionHasNoErrors();

    expect($preform->fresh()->total)->toBe('1500.00');
});

test('a blank price is still filled for someone with models.view', function () {
    $seller = User::factory()->withRole(RoleName::Sales)->create();

    $this->actingAs($seller)
        ->post(route('preforms.store'), catalogPayload($seller, $this->model))
        ->assertSessionHasNoErrors();

    expect(Preform::query()->sole()->total)->toBe('4321.00');
});

test('the edit form and the showroom pages carry no catalog price either', function () {
    $item = ShowroomDisplayItem::factory()->for($this->model)->create(['price' => '1111.00']);
    $preform = Preform::factory()->create();
    $preform->lines()->create(['item_name' => 'Milano', 'furniture_model_id' => $this->model->id, 'sale_unit' => 'set', 'quantity' => 1, 'unit_price' => '1000', 'line_total' => '1000']);
    $seller = writerWithoutPrices();

    $this->actingAs($seller)
        ->get(route('preforms.edit', $preform))
        ->assertInertia(fn (Assert $page) => $page
            ->missing("line_models.{$this->model->id}.set_retail_price")
            ->missing("line_models.{$this->model->id}.price")
            ->missing("line_models.{$this->model->id}.pieces.0.retail_price"));

    $this->actingAs($seller)
        ->get(route('showroom-display.show', $item))
        ->assertInertia(fn (Assert $page) => $page
            // The price tag on the floor is the item's own, not the catalog's.
            ->where('item.price', '1111.00')
            ->missing('item.model.set_retail_price')
            ->missing('model.set_retail_price')
            ->missing('model.pieces.0.retail_price'));
});

test('a model history shows price changes only to someone with models.view', function () {
    // Someone who manages users sees what others changed on their pages.
    Role::findByName(RoleName::Factory->value)->givePermissionTo(PermissionName::UsersView->value);
    $admin = User::factory()->withRole(RoleName::Admin)->create();
    $this->actingAs($admin);
    $this->model->update(['set_retail_price' => '5555.00', 'name' => 'Milano II']);
    $this->model->update(['set_wholesale_price' => '4444.00']);

    $changed = function (User $viewer) use ($admin): array {
        $fields = [];

        // Full closures: an arrow function would capture $fields by value.
        $this->actingAs($viewer)
            ->get(route('admin.users.show', $admin))
            ->assertInertia(function (Assert $page) use (&$fields): void {
                $page->loadDeferredProps(function (Assert $reload) use (&$fields): void {
                    $reload->where('activity', function ($entries) use (&$fields): bool {
                        $fields = collect($entries)
                            ->where('subject.type', 'model')
                            ->where('event', 'updated')
                            ->flatMap(fn ($entry) => collect($entry['changes'])->pluck('field'))
                            ->sort()
                            ->values()
                            ->all();

                        return true;
                    });
                });
            });

        return $fields;
    };

    expect($changed(User::factory()->withRole(RoleName::Factory)->create()))->toBe(['name'])
        ->and($changed($admin))->toBe(['name', 'set_retail_price', 'set_wholesale_price']);
});
