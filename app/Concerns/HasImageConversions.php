<?php

namespace App\Concerns;

use Spatie\Image\Enums\Fit;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * The image conversions every Zawaya photo gets: a `thumb` for cards and lists
 * and a `medium` for detail pages and the lightbox, both WebP. The original is
 * kept untouched. Conversions run during the upload so they exist immediately.
 */
trait HasImageConversions
{
    use InteractsWithMedia;

    /**
     * File types accepted for photos (validated in Form Requests too).
     *
     * @var list<string>
     */
    public const array IMAGE_MIME_TYPES = ['image/jpeg', 'image/png', 'image/webp'];

    public function registerMediaConversions(?Media $media = null): void
    {
        $this->addMediaConversion('thumb')
            ->nonQueued()
            ->nonOptimized()
            ->fit(Fit::Max, 640, 640)
            ->format('webp')
            ->quality(80);

        $this->addMediaConversion('medium')
            ->nonQueued()
            ->nonOptimized()
            ->fit(Fit::Max, 1600, 1600)
            ->format('webp')
            ->quality(82);
    }
}
