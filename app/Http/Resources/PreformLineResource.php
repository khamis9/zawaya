<?php

namespace App\Http\Resources;

use App\Models\PreformLine;
use App\Models\PreformLinePiece;
use App\Support\LineDestinations;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * @mixin PreformLine
 */
class PreformLineResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $photo = $this->relationLoaded('furnitureModel') ? $this->furnitureModel?->photo() : null;
        // Line prices follow the preform's money: not for the factory's view.
        $seesMoney = $request->user() !== null && ! $request->user()->seesFactoryViewOnly();

        return [
            'id' => $this->id,
            'type' => $this->isCustom() ? 'custom' : 'catalog',
            'furniture_model_id' => $this->furniture_model_id,
            'item_name' => $this->item_name,
            'category' => $this->category,
            'source' => $this->source->value,
            // Showroom only: names the suppliers the line was ordered from.
            'destinations' => $this->when(
                $this->resource->relationLoaded('productionOrders') && $this->resource->relationLoaded('supplierOrderLines'),
                fn () => LineDestinations::of($this->resource),
            ),
            'sale_unit' => $this->sale_unit?->value,
            'color' => $this->color,
            'notes' => $this->notes,
            'remarks' => $this->remarks,
            'quantity' => $this->quantity,
            'unit_price' => $this->when($seesMoney, fn () => $this->unit_price),
            'line_total' => $this->when($seesMoney, fn () => $this->line_total),
            'pieces' => $this->whenLoaded('pieces', fn () => $this->pieces->map(fn (PreformLinePiece $piece): array => [
                'id' => $piece->id,
                'piece_id' => $piece->furniture_model_piece_id,
                // The model the piece belongs to (a line can hold several).
                'model_id' => $piece->furniture_model_id,
                'name' => $piece->piece_name,
                'size_type' => $piece->size_type,
                'quantity' => $piece->quantity,
                'unit_price' => $this->when($seesMoney, fn () => $piece->unit_price),
                'line_total' => $this->when($seesMoney, fn () => $piece->line_total),
            ])->all()),
            'photo' => $photo === null ? null : new ImageResource($photo),
            // The line's own photos (details, measurements): never on the customer's print.
            'images' => $this->whenLoaded('media', fn (): array => array_values($this->getMedia('images')
                ->map(fn (Media $media): ImageResource => new ImageResource($media))
                ->all())),
            'has_production_order' => $this->whenCounted('productionOrders', fn (int $count): bool => $count > 0),
        ];
    }
}
