<?php

namespace App\Actions\Media;

use App\Support\PhpIni;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Spatie\MediaLibrary\HasMedia;

/**
 * Replace or remove a record's single photo (the `photo` collection), and
 * generate its thumb and medium conversions right away.
 */
class SyncPhoto
{
    /**
     * @return array{old: string|null, new: string|null}|null the change (original file names), or null when nothing changed
     */
    public static function handle(HasMedia $record, ?UploadedFile $file, bool $remove = false): ?array
    {
        $previous = $record->getFirstMedia('photo');

        if ($file !== null) {
            self::allowLargeImages();
            StripPhotoMetadata::handle($file);

            $media = $record->addMedia($file)
                ->usingName(Str::limit(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME), 120, ''))
                ->usingFileName('photo-'.Str::lower(Str::random(10)).'.'.$file->guessExtension())
                ->toMediaCollection('photo');

            return ['old' => $previous?->name, 'new' => $media->name];
        }

        if ($remove && $previous !== null) {
            $record->clearMediaCollection('photo');

            return ['old' => $previous->name, 'new' => null];
        }

        return null;
    }

    /**
     * Decoding a large camera photo needs more than PHP's default 128M.
     */
    public static function allowLargeImages(): void
    {
        if (ini_get('memory_limit') !== '-1' && PhpIni::bytes('memory_limit') < 512 * 1024 * 1024) {
            ini_set('memory_limit', '512M');
        }
    }
}
