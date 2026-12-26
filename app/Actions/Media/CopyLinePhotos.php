<?php

namespace App\Actions\Media;

use Illuminate\Database\Eloquent\Model;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\MediaCollections\FileAdder;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * Bring photos from one record onto another's `images`: a preform line's photos
 * onto the production orders and supplier order lines made for it, and a
 * supplier item's photos onto the order lines it fills. Each copy remembers the
 * photo it came from (the `source` property), so a photo removed at the source
 * takes its copy with it. Only the change is applied: a copy removed by hand
 * never comes back.
 */
class CopyLinePhotos
{
    /** Copies of a preform line's photos. */
    public const string SOURCE = 'preform_line_media_id';

    /** Copies of a catalog model's photo. */
    public const string MODEL_SOURCE = 'model_media_id';

    /** Copies of a supplier item's photos. */
    public const string ITEM_SOURCE = 'supplier_item_media_id';

    /**
     * @param  iterable<Media>  $added  photos to copy
     * @param  list<int>  $removedIds  source photos whose copies go
     * @return array{old: string|null, new: string|null}|null the change as lists of file names, or null when nothing changed
     */
    public static function handle(HasMedia&Model $target, iterable $added, array $removedIds = [], string $source = self::SOURCE): ?array
    {
        $removed = $removedIds === [] ? collect() : $target->getMedia('images')
            ->filter(fn (Media $media): bool => in_array((int) $media->getCustomProperty($source), $removedIds, true));

        foreach ($removed as $media) {
            $media->delete();
        }

        $copied = [];

        foreach ($added as $media) {
            SyncPhoto::allowLargeImages();

            $copied[] = $media->copy(
                $target,
                'images',
                fileAdderCallback: fn (FileAdder $adder): FileAdder => $adder->withCustomProperties([$source => $media->id]),
            )->name;
        }

        if ($removed->isEmpty() && $copied === []) {
            return null;
        }

        // The relation was read before the change.
        $target->unsetRelation('media');

        return [
            'old' => $removed->isEmpty() ? null : $removed->pluck('name')->implode(', '),
            'new' => $copied === [] ? null : implode(', ', $copied),
        ];
    }

    /**
     * Drop every copy that came from this source.
     */
    public static function forget(HasMedia&Model $target, string $source): void
    {
        $copies = $target->getMedia('images')->filter(fn (Media $media): bool => $media->hasCustomProperty($source));

        foreach ($copies as $media) {
            $media->delete();
        }

        $target->unsetRelation('media');
    }
}
