<?php

namespace App\Http\Resources;

use App\Enums\PermissionName;
use App\Models\StockItem;
use App\Models\StockItemPiece;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * Goods in the warehouse. `image` is the item's first photo, or the model's
 * photo when it has none (`image_source` says which). The sale price is sent
 * only with `models.view` and the cost price only with `models.view_cost`
 * (the same gates as the catalogue): for everyone else the keys are absent.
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
        $user = $request->user();
        $images = $this->getMedia('images');
        $photo = $images->first();
        $modelPhoto = $this->furniture_model_id !== null && $this->relationLoaded('furnitureModel') ? $this->furnitureModel?->photo() : null;
        $image = $photo ?? $modelPhoto;

        return [
            'id' => $this->id,
            'kind' => $this->kind->value,
            'customer' => $this->whenLoaded('customer', fn () => $this->customer === null ? null : ['id' => $this->customer->id, 'name' => $this->customer->name]),
            'customer_id' => $this->customer_id,
            'preform' => $this->whenLoaded('preform', fn () => $this->preform === null ? null : ['id' => $this->preform->id, 'number' => $this->preform->number]),
            'preform_id' => $this->preform_id,
            'reason' => $this->reason,
            'furniture_model_id' => $this->furniture_model_id,
            'model' => $this->whenLoaded('furnitureModel', fn () => $this->furnitureModel === null ? null : [
                'id' => $this->furnitureModel->id,
                'name' => $this->furnitureModel->name,
                'archived' => $this->furnitureModel->trashed(),
            ]),
            'name' => $this->name,
            'category' => $this->category,
            'quantity' => $this->quantity,
            'pieces' => $this->whenLoaded('pieces', fn () => $this->pieces->map(fn (StockItemPiece $piece): array => [
                'id' => $piece->id,
                'furniture_model_piece_id' => $piece->furniture_model_piece_id,
                'name' => $piece->name,
                'size_type' => $piece->size_type,
                'side' => $piece->side?->value,
                'quantity' => $piece->quantity,
                'length_cm' => $piece->length_cm,
                'depth_cm' => $piece->depth_cm,
            ])->values()->all()),
            'color' => $this->color,
            'sale_price' => $this->when((bool) $user?->can(PermissionName::ModelsView->value), fn () => $this->sale_price),
            'cost_price' => $this->when((bool) $user?->can(PermissionName::ModelsViewCost->value), fn () => $this->cost_price),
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
            'images' => $images->map(fn (Media $media): ImageResource => new ImageResource($media))->values()->all(),
            'image' => $image === null ? null : new ImageResource($image),
            'image_source' => $photo !== null ? 'item' : ($modelPhoto !== null ? 'model' : null),
            'created_by' => $this->whenLoaded('creator', fn () => $this->creator === null ? null : ['id' => $this->creator->id, 'name' => $this->creator->name]),
            'created_at' => $this->created_at?->toIso8601String(),
            'deleted_at' => $this->deleted_at?->toIso8601String(),
        ];
    }
}
