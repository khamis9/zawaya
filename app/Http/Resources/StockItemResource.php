<?php

namespace App\Http\Resources;

use App\Models\StockItem;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A piece of ready stock. `image` is the item's own photo, or the model's
 * photo when it has none (`image_source` says which).
 *
 * @mixin StockItem
 */
class StockItemResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $photo = $this->photo();
        $modelPhoto = $this->furniture_model_id !== null && $this->relationLoaded('furnitureModel') ? $this->furnitureModel?->photo() : null;
        $image = $photo ?? $modelPhoto;

        return [
            'id' => $this->id,
            'furniture_model_id' => $this->furniture_model_id,
            'model' => $this->whenLoaded('furnitureModel', fn () => $this->furnitureModel === null ? null : [
                'id' => $this->furnitureModel->id,
                'name' => $this->furnitureModel->name,
                'archived' => $this->furnitureModel->trashed(),
            ]),
            'name' => $this->name,
            'quantity' => $this->quantity,
            'contents' => $this->contents,
            'color' => $this->color,
            'stocked_on' => $this->stocked_on->toDateString(),
            'location' => $this->location,
            'notes' => $this->notes,
            'status' => $this->status->value,
            'status_changed_on' => $this->status_changed_on?->toDateString(),
            'status_note' => $this->status_note,
            'sold_preform' => $this->whenLoaded('soldPreform', fn () => $this->soldPreform === null ? null : [
                'id' => $this->soldPreform->id,
                'number' => $this->soldPreform->number,
            ]),
            // The showroom display item this stock came from, when it moved to the warehouse from the floor.
            'showroom_display_item' => $this->whenLoaded('showroomDisplayItem', fn () => $this->showroomDisplayItem === null ? null : [
                'id' => $this->showroomDisplayItem->id,
                'name' => $this->showroomDisplayItem->furnitureModel->name,
                'status' => $this->showroomDisplayItem->status->value,
            ]),
            'photo' => $photo === null ? null : new ImageResource($photo),
            'image' => $image === null ? null : new ImageResource($image),
            'image_source' => $photo !== null ? 'item' : ($modelPhoto !== null ? 'model' : null),
            'created_by' => $this->whenLoaded('creator', fn () => $this->creator === null ? null : ['id' => $this->creator->id, 'name' => $this->creator->name]),
            'created_at' => $this->created_at?->toIso8601String(),
            'deleted_at' => $this->deleted_at?->toIso8601String(),
        ];
    }
}
