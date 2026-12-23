<?php

namespace App\Http\Resources;

use App\Enums\RoleName;
use App\Models\ShowroomDisplayItem;
use App\Models\ShowroomDisplayItemPiece;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Something on the showroom floor. `image` is the item's own photo, or the
 * model's photo when it has none (`image_source` says which).
 *
 * @mixin ShowroomDisplayItem
 */
class ShowroomDisplayItemResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $photo = $this->photo();
        $modelPhoto = $this->relationLoaded('furnitureModel') ? $this->furnitureModel?->photo() : null;
        $image = $photo ?? $modelPhoto;

        return [
            'id' => $this->id,
            // Null for a supplier's item (see `supplier_item`).
            'model' => $this->whenLoaded('furnitureModel', fn () => $this->furnitureModel === null ? null : [
                'id' => $this->furnitureModel->id,
                'name' => $this->furnitureModel->name,
                'category' => $this->furnitureModel->category,
                'archived' => $this->furnitureModel->trashed(),
            ]),
            'furniture_model_id' => $this->furniture_model_id,
            // The supplier's item the display item was made from, when it has no model of ours.
            'supplier_item' => $this->whenLoaded('supplierItem', fn () => $this->supplierItem === null ? null : [
                'id' => $this->supplierItem->id,
                'name' => $this->supplierItem->name,
                'supplier' => ['name' => $this->supplierItem->supplier->name],
            ]),
            'sale_unit' => $this->sale_unit->value,
            'item_name' => $this->item_name,
            'quantity' => $this->quantity,
            'pieces' => $this->whenLoaded('pieces', fn () => $this->pieces->map(fn (ShowroomDisplayItemPiece $piece): array => [
                'id' => $piece->id,
                'piece_id' => $piece->furniture_model_piece_id,
                // The piece's own model (it can differ from the item's model).
                'model_id' => $piece->furniture_model_id,
                'model_name' => $piece->relationLoaded('furnitureModel') ? $piece->furnitureModel?->name : null,
                'name' => $piece->piece_name,
                'quantity' => $piece->quantity,
            ])->all()),
            'color' => $this->color,
            // Never for the factory role: a display price is money.
            'price' => $this->when($request->user()?->hasRole(RoleName::Factory->value) !== true, $this->price),
            'displayed_on' => $this->displayed_on->toDateString(),
            'status' => $this->status->value,
            'status_changed_on' => $this->status_changed_on?->toDateString(),
            // retail or wholesale, once sold (null otherwise).
            'sale_channel' => $this->sale_channel,
            // Who bought it (and on which preform), once sold.
            'sold_customer' => $this->whenLoaded('soldCustomer', fn () => $this->soldCustomer === null ? null : ['id' => $this->soldCustomer->id, 'name' => $this->soldCustomer->name]),
            'sold_preform' => $this->whenLoaded('soldPreform', fn () => $this->soldPreform === null ? null : ['id' => $this->soldPreform->id, 'number' => $this->soldPreform->number]),
            // The ready-stock item made when it moved to the warehouse.
            'stock_item' => $this->whenLoaded('stockItem', fn () => $this->stockItem === null ? null : [
                'id' => $this->stockItem->id,
                'name' => $this->stockItem->name,
                'status' => $this->stockItem->status->value,
            ]),
            'notes' => $this->notes,
            'photo' => $photo === null ? null : new ImageResource($photo),
            'image' => $image === null ? null : new ImageResource($image),
            'image_source' => $photo !== null ? 'item' : ($modelPhoto !== null ? 'model' : null),
            'created_by' => $this->whenLoaded('creator', fn () => $this->creator === null ? null : ['id' => $this->creator->id, 'name' => $this->creator->name]),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
            'deleted_at' => $this->deleted_at?->toIso8601String(),
        ];
    }
}
