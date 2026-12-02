<?php

namespace App\Http\Resources;

use App\Enums\PermissionName;
use App\Models\FurnitureModelPiece;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A model piece. Retail and wholesale prices are only included for users with
 * `models.view`, `cost_price` only with `models.view_cost`.
 *
 * @mixin FurnitureModelPiece
 */
class FurnitureModelPieceResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $seesPrices = (bool) $request->user()?->can(PermissionName::ModelsView->value);

        return [
            'id' => $this->id,
            'name' => $this->name,
            'size_type' => $this->size_type,
            'length_cm' => $this->length_cm,
            'depth_cm' => $this->depth_cm,
            'retail_price' => $this->when($seesPrices, fn () => $this->retail_price),
            'wholesale_price' => $this->when($seesPrices, fn () => $this->wholesale_price),
            'cost_price' => $this->when(
                (bool) $request->user()?->can(PermissionName::ModelsViewCost->value),
                fn () => $this->cost_price,
            ),
            'sort_order' => $this->sort_order,
        ];
    }
}
