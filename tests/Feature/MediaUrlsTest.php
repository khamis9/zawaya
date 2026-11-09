<?php

use App\Http\Resources\ImageResource;
use App\Models\FurnitureModel;
use App\Support\PrintFormat;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * A stored photo, without touching the disk: only the URLs it would be served
 * from are of interest here.
 */
function storedPhoto(): Media
{
    return (new Media)->forceFill([
        'id' => 7,
        'model_type' => FurnitureModel::class,
        'model_id' => 1,
        'uuid' => 'c0ffee00-0000-4000-8000-000000000007',
        'collection_name' => 'photo',
        'name' => 'sofa',
        'file_name' => 'sofa.jpg',
        'mime_type' => 'image/jpeg',
        'disk' => 'public',
        'conversions_disk' => 'public',
        'size' => 1024,
        'manipulations' => [],
        'custom_properties' => [],
        'generated_conversions' => ['thumb' => true, 'medium' => true],
        'responsive_images' => [],
    ]);
}

test('photo URLs are relative, so they work from any host that reaches the app', function () {
    // A phone on the LAN, a different port, the production domain: none of them is APP_URL.
    config(['app.url' => 'http://localhost:8000']);

    $photo = storedPhoto();

    expect($photo->getUrl())->toBe('/storage/7/sofa.jpg')
        ->and($photo->getUrl('thumb'))->toBe('/storage/7/conversions/sofa-thumb.webp')
        ->and($photo->getUrl('medium'))->toBe('/storage/7/conversions/sofa-medium.webp');
});

test('the public disk URL is not built from APP_URL', function () {
    expect(config('filesystems.disks.public.url'))->toBe('/storage')
        ->and(parse_url((string) config('filesystems.disks.public.url'), PHP_URL_HOST))->toBeNull();
});

test('every URL sent to the browser for a photo is relative', function () {
    $urls = (new ImageResource(storedPhoto()))->resolve();

    expect($urls['thumb'])->toStartWith('/storage/')
        ->and($urls['medium'])->toStartWith('/storage/')
        ->and($urls['original'])->toStartWith('/storage/')
        ->and(json_encode($urls))->not->toContain('http');
});

test('photos on print pages are relative too', function () {
    $printed = PrintFormat::photos(collect([storedPhoto(), storedPhoto()]));

    expect($printed['urls'])->each->toStartWith('/storage/');
});
