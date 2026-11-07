<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * A stored photo with its conversions: `thumb` for cards and lists, `medium`
 * for detail pages and the lightbox, `original` for zooming in.
 *
 * @mixin Media
 */
class ImageResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'thumb' => $this->conversionUrl('thumb'),
            'medium' => $this->conversionUrl('medium'),
            'original' => $this->getUrl(),
        ];
    }

    private function conversionUrl(string $conversion): string
    {
        return $this->hasGeneratedConversion($conversion) ? $this->getUrl($conversion) : $this->getUrl();
    }
}
