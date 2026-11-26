<?php

namespace App\Http\Resources;

use App\Enums\PermissionName;
use App\Models\FurnitureModel;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A catalog model. Retail and wholesale prices are only included for users
 * with `models.view` (the picker is also used by people without it), and cost
 * prices only with `models.view_cost`; for everyone else the keys are absent,
 * not null.
 *
 * @mixin FurnitureModel
 */
class FurnitureModelResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $photo = $this->photo();
        $seesPrices = (bool) $request->user()?->can(PermissionName::ModelsView->value);

        return [
            'id' => $this->id,
            'name' => $this->name,
            'category' => $this->category->value,
            'description' => $this->description,
            // Whether it sells as a full set (everyone who picks a model needs this).
            'sells_set' => $this->set_retail_price !== null,
            'set_retail_price' => $this->when($seesPrices, fn () => $this->set_retail_price),
            'set_wholesale_price' => $this->when($seesPrices, fn () => $this->set_wholesale_price),
            'set_cost_price' => $this->when(
                (bool) $request->user()?->can(PermissionName::ModelsViewCost->value),
                fn () => $this->set_cost_price,
            ),
            // The one price shown everywhere: the set price, else the sum of the pieces.
            'price' => $this->when($seesPrices, fn () => $this->whenLoaded('pieces', fn () => $this->retailPrice())),
            'wholesale_price' => $this->when($seesPrices, fn () => $this->whenLoaded('pieces', fn () => $this->wholesalePrice())),
            'pieces' => FurnitureModelPieceResource::collection($this->whenLoaded('pieces')),
            'pieces_count' => $this->whenCounted('pieces'),
            'is_active' => $this->is_active,
            'photo' => $photo === null ? null : new ImageResource($photo),
            'created_by' => $this->whenLoaded('creator', fn () => $this->creator === null ? null : ['id' => $this->creator->id, 'name' => $this->creator->name]),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
            'deleted_at' => $this->deleted_at?->toIso8601String(),
        ];
    }
}
