<?php

namespace App\Concerns;

/**
 * Several photos per record (the `images` collection), with the same
 * conversions as single photos.
 */
trait HasImages
{
    use HasImageConversions;

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('images')
            ->acceptsMimeTypes(self::IMAGE_MIME_TYPES);
    }
}
