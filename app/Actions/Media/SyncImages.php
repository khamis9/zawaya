<?php

namespace App\Actions\Media;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * Add photos to a record's `images` collection and remove chosen ones.
 * Ids that don't belong to the record are ignored.
 */
class SyncImages
{
    /**
     * @param  list<UploadedFile>  $files
     * @param  list<int>  $removeIds
     * @return array{old: string|null, new: string|null}|null the change as lists of file names, or null when nothing changed
     */
    public static function handle(HasMedia $record, array $files, array $removeIds): ?array
    {
        $before = $record->getMedia('images');
        $removed = $before->filter(fn (Media $media): bool => in_array($media->id, $removeIds, true));

        foreach ($removed as $media) {
            $media->delete();
        }

        $added = [];

        foreach ($files as $file) {
            SyncPhoto::allowLargeImages();
            StripPhotoMetadata::handle($file);

            $added[] = $record->addMedia($file)
                ->usingName(Str::limit(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME), 120, ''))
                ->usingFileName('photo-'.Str::lower(Str::random(10)).'.'.$file->guessExtension())
                ->toMediaCollection('images')
                ->name;
        }

        if ($removed->isEmpty() && $added === []) {
            return null;
        }

        return [
            'old' => $removed->isEmpty() ? null : $removed->pluck('name')->implode(', '),
            'new' => $added === [] ? null : implode(', ', $added),
        ];
    }
}
