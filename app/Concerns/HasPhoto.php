<?php

namespace App\Concerns;

use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * One photo per record (a new upload replaces the previous one).
 */
trait HasPhoto
{
    use HasImageConversions;

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('photo')
            ->singleFile()
            ->acceptsMimeTypes(self::IMAGE_MIME_TYPES);
    }

    public function photo(): ?Media
    {
        return $this->getFirstMedia('photo');
    }
}
