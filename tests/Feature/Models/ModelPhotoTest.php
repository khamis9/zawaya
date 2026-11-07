<?php

use App\Enums\RoleName;
use App\Models\FurnitureModel;
use App\Models\ShowroomDisplayItem;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    Storage::fake('public');
});

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function photoPayload(FurnitureModel $model, array $overrides = []): array
{
    return [
        '_method' => 'put',
        'name' => $model->name,
        'category' => $model->category->value,
        'set_retail_price' => $model->set_retail_price,
        'set_wholesale_price' => $model->set_wholesale_price,
        'set_cost_price' => $model->set_cost_price,
        'is_active' => '1',
        ...$overrides,
    ];
}

test('an uploaded photo is stored with a thumbnail and a medium WebP', function () {
    $model = FurnitureModel::factory()->create();

    $this->actingAs(User::factory()->withRole(RoleName::Admin)->create())
        ->post(route('models.update', $model), photoPayload($model, [
            'photo' => UploadedFile::fake()->image('milano-sofa.jpg', 2000, 1500),
        ]))
        ->assertSessionHasNoErrors();

    $media = $model->fresh()->photo();

    expect($media)->not->toBeNull()
        ->and($media->name)->toBe('milano-sofa')
        ->and($media->hasGeneratedConversion('thumb'))->toBeTrue()
        ->and($media->hasGeneratedConversion('medium'))->toBeTrue();

    Storage::disk('public')->assertExists($media->getPathRelativeToRoot());
    Storage::disk('public')->assertExists($media->getPathRelativeToRoot('thumb'));
    Storage::disk('public')->assertExists($media->getPathRelativeToRoot('medium'));
    expect($media->getPathRelativeToRoot('thumb'))->toEndWith('.webp');

    [$width] = getimagesizefromstring(Storage::disk('public')->get($media->getPathRelativeToRoot('thumb')));
    expect($width)->toBe(640);
});

test('a new photo replaces the old one and the change is recorded', function () {
    $admin = User::factory()->withRole(RoleName::Admin)->create();
    $model = FurnitureModel::factory()->create();
    $model->addMedia(UploadedFile::fake()->image('first.jpg', 800, 600))->usingName('first')->toMediaCollection('photo');
    $old = $model->photo();

    $this->actingAs($admin)->post(route('models.update', $model), photoPayload($model, [
        'photo' => UploadedFile::fake()->image('second.png', 800, 600),
    ]));

    $model->refresh();

    expect($model->getMedia('photo'))->toHaveCount(1)
        ->and($model->photo()?->name)->toBe('second');
    Storage::disk('public')->assertMissing($old->getPathRelativeToRoot());

    $entry = Activity::query()->where('subject_id', $model->id)->where('event', 'updated')->sole();
    expect($entry->attribute_changes->toArray())->toBe([
        'attributes' => ['photo' => 'second'],
        'old' => ['photo' => 'first'],
    ]);
});

test('the photo can be removed', function () {
    $model = FurnitureModel::factory()->create();
    $model->addMedia(UploadedFile::fake()->image('first.jpg', 800, 600))->toMediaCollection('photo');

    $this->actingAs(User::factory()->withRole(RoleName::Admin)->create())
        ->post(route('models.update', $model), photoPayload($model, ['remove_photo' => '1']));

    expect($model->fresh()->photo())->toBeNull();
});

test('rejects files that are not photos and photos over 10 MB', function (UploadedFile $file) {
    $model = FurnitureModel::factory()->create();

    $this->actingAs(User::factory()->withRole(RoleName::Admin)->create())
        ->post(route('models.update', $model), photoPayload($model, ['photo' => $file]))
        ->assertSessionHasErrors('photo');

    expect($model->fresh()->photo())->toBeNull();
})->with([
    'a PDF' => fn () => UploadedFile::fake()->create('price-list.pdf', 200, 'application/pdf'),
    'an SVG' => fn () => UploadedFile::fake()->create('logo.svg', 10, 'image/svg+xml'),
    'over 10 MB' => fn () => UploadedFile::fake()->image('huge.jpg', 1000, 800)->size(10 * 1024 + 1),
]);

test('a display item without its own photo shows the model photo', function () {
    $model = FurnitureModel::factory()->create();
    $model->addMedia(UploadedFile::fake()->image('model.jpg', 800, 600))->toMediaCollection('photo');
    $item = ShowroomDisplayItem::factory()->for($model)->create();

    $this->actingAs(User::factory()->withRole(RoleName::Sales)->create())
        ->get(route('showroom-display.show', $item))
        ->assertInertia(fn (Assert $page) => $page
            ->where('item.photo', null)
            ->where('item.image_source', 'model')
            ->where('item.image.id', $model->photo()?->id));
});
