<?php

namespace App\Http\Resources;

use App\Enums\PermissionName;
use App\Models\FurnitureModelPiece;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A model piece. `cost_price` is only included for users with `models.view_cost`.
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
        return [
            'id' => $this->id,
            'name' => $this->name,
            'size_type' => $this->size_type?->value,
            'retail_price' => $this->retail_price,
            'wholesale_price' => $this->wholesale_price,
            'cost_price' => $this->when(
                (bool) $request->user()?->can(PermissionName::ModelsViewCost->value),
                fn () => $this->cost_price,
            ),
            'sort_order' => $this->sort_order,
        ];
    }
}
