<?php

namespace App\Actions\ProductionOrders;

use App\Actions\Media\SyncPhoto;
use App\Models\ProductionOrder;
use Spatie\MediaLibrary\MediaCollections\FileAdder;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * Bring a preform line's photos onto a production order made from it, so the
 * factory sees them. Each copy remembers the line photo it came from, so a
 * photo removed from the line takes its copy with it. Only the change is
 * applied: a copy the showroom removed from the order by hand never comes back.
 */
class CopyLinePhotos
{
    public const string SOURCE = 'preform_line_media_id';

    /**
     * @param  iterable<Media>  $added  line photos to copy
     * @param  list<int>  $removedIds  line photos whose copies go
     * @return array{old: string|null, new: string|null}|null the change as lists of file names, or null when nothing changed
     */
    public static function handle(ProductionOrder $order, iterable $added, array $removedIds = []): ?array
    {
        $removed = $removedIds === [] ? collect() : $order->getMedia('images')
            ->filter(fn (Media $media): bool => in_array((int) $media->getCustomProperty(self::SOURCE), $removedIds, true));

        foreach ($removed as $media) {
            $media->delete();
        }

        $copied = [];

        foreach ($added as $media) {
            SyncPhoto::allowLargeImages();

            $copied[] = $media->copy(
                $order,
                'images',
                fileAdderCallback: fn (FileAdder $adder): FileAdder => $adder->withCustomProperties([self::SOURCE => $media->id]),
            )->name;
        }

        if ($removed->isEmpty() && $copied === []) {
            return null;
        }

        return [
            'old' => $removed->isEmpty() ? null : $removed->pluck('name')->implode(', '),
            'new' => $copied === [] ? null : implode(', ', $copied),
        ];
    }
}
