<?php

namespace App\Actions\Media;

use Illuminate\Http\UploadedFile;
use Spatie\Image\Enums\ImageDriver;
use Spatie\Image\Image;

/**
 * Re-encode an uploaded photo in place before it is stored, so the original
 * kept under /storage (public, opened full size in the lightbox) carries no
 * EXIF: phone photos hold the GPS position where they were taken, and
 * maintenance photos are taken in customers' homes. GD turns the pixels the
 * way the EXIF orientation says first, so the photo still stands upright.
 * Re-encoding also drops anything appended to the image data.
 */
class StripPhotoMetadata
{
    public static function handle(UploadedFile $file): void
    {
        $path = $file->getRealPath();
        $extension = $file->guessExtension();

        if ($path === false || ! in_array($extension, ['jpg', 'jpeg', 'png', 'webp'], true)) {
            return;
        }

        Image::useImageDriver(ImageDriver::Gd)
            ->loadFile($path)
            ->format($extension)
            ->quality(90)
            ->save($path);

        clearstatcache(true, $path);
    }
}
