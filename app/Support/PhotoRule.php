<?php

namespace App\Support;

use App\Http\Requests\SaveFurnitureModelRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\File;

/**
 * The one rule for an uploaded photo, everywhere: a JPEG, PNG or WebP (by its
 * content), at most 10 MB, and at most 12,000 pixels a side. A small file can
 * still decode to an enormous bitmap; past that size GD runs out of memory and
 * the upload would end in a server error instead of a message.
 */
class PhotoRule
{
    public const int MAX_SIDE_PIXELS = 12000;

    public static function make(): File
    {
        return File::image()
            ->types(['jpg', 'jpeg', 'png', 'webp'])
            ->max(SaveFurnitureModelRequest::MAX_PHOTO_KB)
            ->dimensions(Rule::dimensions()->maxWidth(self::MAX_SIDE_PIXELS)->maxHeight(self::MAX_SIDE_PIXELS));
    }
}
