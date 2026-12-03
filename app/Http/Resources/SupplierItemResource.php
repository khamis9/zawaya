<?php

namespace App\Http\Resources;

use App\Models\SupplierItem;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * An item of a supplier's catalog. The buy price is only sent to people who see
 * costs or supplier orders, the sale prices to people who see model prices; the
 * keys are absent otherwise.
 *
 * @mixin SupplierItem
 */
class SupplierItemResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var User|null $user */
        $user = $request->user();

        return [
            'id' => $this->id,
            'supplier_id' => $this->supplier_id,
            'supplier' => $this->whenLoaded('supplier', fn () => ['id' => $this->supplier->id, 'name' => $this->supplier->name]),
            'name' => $this->name,
            'category' => $this->category,
            'description' => $this->description,
            'buy_price' => $this->when($user !== null && SupplierItem::seesBuyPrice($user), fn () => $this->buy_price),
            'wholesale_price' => $this->when($user !== null && SupplierItem::seesSalePrices($user), fn () => $this->wholesale_price),
            'retail_price' => $this->when($user !== null && SupplierItem::seesSalePrices($user), fn () => $this->retail_price),
            'archived_at' => $this->archived_at?->toIso8601String(),
            'images' => $this->whenLoaded('media', fn (): array => array_values($this->getMedia('images')
                ->map(fn (Media $media): array => (new ImageResource($media))->resolve($request))
                ->all())),
        ];
    }
}
