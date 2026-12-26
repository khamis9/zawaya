<?php

use App\Enums\RoleName;
use App\Models\Customer;
use App\Models\FurnitureModel;
use App\Models\Preform;
use App\Models\ProductionOrder;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
});

/**
 * @param  array<string, mixed>  $line
 * @return array<string, mixed>
 */
function remarksPayload(Customer $customer, User $seller, array $line): array
{
    return [
        'customer_id' => $customer->id,
        'seller_id' => $seller->id,
        'order_date' => '2026-11-01',
        'delivery_date' => '2026-12-01',
        'lines' => [['type' => 'custom', 'item_name' => 'TV unit', 'category' => 'other', 'quantity' => 1, 'unit_price' => '300', ...$line]],
    ];
}

test('a line keeps its notes apart from its details, and the notes are logged', function () {
    $seller = User::factory()->withRole(RoleName::Sales)->create();
    $customer = Customer::factory()->create();

    $this->actingAs($seller)
        ->post(route('preforms.store'), remarksPayload($customer, $seller, ['notes' => 'Oak, 180 cm', 'remarks' => 'Customer will confirm the colour']))
        ->assertSessionHasNoErrors();

    $preform = Preform::query()->sole();
    $line = $preform->lines->sole();

    expect($line->notes)->toBe('Oak, 180 cm')
        ->and($line->remarks)->toBe('Customer will confirm the colour');

    $this->actingAs($seller)
        ->put(route('preforms.update', $preform), remarksPayload($customer, $seller, ['id' => $line->id, 'notes' => 'Oak, 180 cm', 'remarks' => 'Colour confirmed']))
        ->assertSessionHasNoErrors();

    expect($line->fresh()->remarks)->toBe('Colour confirmed');

    $changes = Activity::query()->where('subject_type', $preform->getMorphClass())->where('event', 'updated')->get()
        ->pluck('attribute_changes')->toJson();

    expect($changes)->toContain('Colour confirmed');

    // Cleared again: the column is nullable.
    $this->actingAs($seller)
        ->put(route('preforms.update', $preform), remarksPayload($customer, $seller, ['id' => $line->id, 'notes' => 'Oak, 180 cm', 'remarks' => null]))
        ->assertSessionHasNoErrors();

    expect($line->fresh()->remarks)->toBeNull();
});

test('production orders get the details and the notes, and print them', function () {
    $seller = User::factory()->withRole(RoleName::Sales)->create();
    $preform = Preform::factory()->create();
    $preform->lines()->create([
        'item_name' => 'TV unit',
        'category' => 'other',
        'quantity' => 1,
        'unit_price' => '300',
        'line_total' => '300',
        'notes' => 'Oak, 180 cm',
        'remarks' => 'Leave room for the cables',
    ]);

    $this->actingAs($seller)->post(route('production-orders.generate', $preform))->assertSessionHasNoErrors();

    $order = ProductionOrder::query()->sole();

    expect($order->details)->toBe('Oak, 180 cm')
        ->and($order->remarks)->toBe('Leave room for the cables');

    $order->forceFill(['sent_at' => now()])->save();

    $this->actingAs($seller)
        ->get(route('print.production-order', $order))
        ->assertOk()
        ->assertSee('Leave room for the cables');
});

test('a model photo is copied onto a generated production order', function () {
    Storage::fake('public');
    $seller = User::factory()->withRole(RoleName::Sales)->create();
    $model = FurnitureModel::factory()->create();
    $model->addMedia(UploadedFile::fake()->image('model.jpg'))->toMediaCollection('photo');
    $preform = Preform::factory()->create();
    $preform->lines()->create([
        'furniture_model_id' => $model->id,
        'item_name' => 'Sofa',
        'category' => 'other',
        'quantity' => 1,
        'unit_price' => '300',
        'line_total' => '300',
    ]);
    $preform->lines()->create(['item_name' => 'No photo', 'category' => 'other', 'quantity' => 1, 'unit_price' => '1', 'line_total' => '1']);

    $this->actingAs($seller)->post(route('production-orders.generate', $preform))->assertSessionHasNoErrors();

    $withModel = ProductionOrder::query()->where('model_name', 'Sofa')->sole();
    $without = ProductionOrder::query()->where('model_name', 'No photo')->sole();

    expect($withModel->getMedia('images'))->toHaveCount(1)
        ->and($withModel->getFirstMedia('images')->getCustomProperty('model_media_id'))->toBe($model->getFirstMedia('photo')->id)
        ->and($without->getMedia('images'))->toHaveCount(0);
});

test('the customer print shows details and notes under each other', function () {
    $preform = Preform::factory()->create();
    $preform->lines()->create([
        'item_name' => 'TV unit',
        'quantity' => 1,
        'unit_price' => '300',
        'line_total' => '300',
        'notes' => 'Oak, 180 cm',
        'remarks' => 'Deliver after the paint dries',
    ]);

    $this->actingAs(User::factory()->withRole(RoleName::Sales)->create())
        ->get(route('print.preform', $preform))
        ->assertOk()
        ->assertSee('Oak, 180 cm')
        ->assertSee('Deliver after the paint dries');
});
